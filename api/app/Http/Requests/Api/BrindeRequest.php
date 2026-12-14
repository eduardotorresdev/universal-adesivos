<?php

namespace App\Http\Requests\Api;

use App\Enums\CondicaoBrinde;
use App\Enums\PeriodoLimiteBrinde;
use App\Enums\PublicoBrinde;
use App\Models\Brinde;
use App\Models\Categoria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BrindeRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $tipo = $this->input('condicao_tipo');

        $zeroOut = match ($tipo) {
            CondicaoBrinde::ValorTotal->value => ['condicao_categoria_id', 'condicao_produto_id', 'condicao_quantidade'],
            CondicaoBrinde::ValorCategoria->value => ['condicao_produto_id', 'condicao_quantidade'],
            CondicaoBrinde::ProdutoGatilho->value => ['condicao_valor', 'condicao_categoria_id'],
            default => [],
        };

        $this->merge(array_fill_keys($zeroOut, null));
    }

    public function rules()
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'condicao_tipo' => ['required', Rule::enum(CondicaoBrinde::class)],
            'condicao_valor' => ['required_if:condicao_tipo,valor_total,valor_categoria', 'nullable', 'numeric', 'gt:0'],
            'condicao_categoria_id' => ['required_if:condicao_tipo,valor_categoria', 'nullable', 'integer', Categoria::regraExiste()],
            'condicao_produto_id' => ['required_if:condicao_tipo,produto_gatilho', 'nullable', 'integer', 'exists:produtos,id'],
            'condicao_quantidade' => ['required_if:condicao_tipo,produto_gatilho', 'nullable', 'integer', 'min:1'],
            'brinde_produto_id' => ['required', 'integer', 'exists:produtos,id'],
            'brinde_quantidade' => ['sometimes', 'integer', 'min:1'],
            'publico' => ['required', Rule::enum(PublicoBrinde::class)],
            'limite_total' => ['nullable', 'integer', 'min:1'],
            'limite_por_cliente' => ['nullable', 'integer', 'min:1'],
            'limite_por_cliente_periodo' => ['sometimes', Rule::enum(PeriodoLimiteBrinde::class)],
            'prioridade' => ['sometimes', 'integer', 'min:0'],
            'ativo' => ['sometimes', 'boolean'],
            'validade' => ['nullable', 'date', ...$this->regraValidadeFutura()],
            // Segmento só faz sentido para logado: convidado não está em roster nenhum (#122, como na recomendação).
            'segmento_id' => ['sometimes', 'nullable', 'integer', Rule::exists('segmentos', 'id')->whereNull('deleted_at'), 'prohibited_unless:publico,logado'],
        ];
    }

    // Só barra data passada quando a validade muda: editar um brinde já vencido sem tocar na data continua possível.
    private function regraValidadeFutura(): array
    {
        $id = $this->route('id');
        $atual = $id ? Brinde::find($id)?->validade?->toDateString() : null;

        if ($atual !== null && $atual === $this->input('validade')) {
            return [];
        }

        return ['after_or_equal:'.today('America/Sao_Paulo')->toDateString()];
    }

    public function messages()
    {
        return [
            'condicao_valor.required_if' => 'Informe o valor da condição para este tipo de brinde.',
            'condicao_categoria_id.required_if' => 'Informe a categoria gatilho para este tipo de brinde.',
            'condicao_produto_id.required_if' => 'Informe o produto gatilho para este tipo de brinde.',
            'condicao_quantidade.required_if' => 'Informe a quantidade gatilho para este tipo de brinde.',
            'condicao_categoria_id.exists' => 'A categoria informada não existe.',
            'condicao_produto_id.exists' => 'O produto gatilho informado não existe.',
            'brinde_produto_id.exists' => 'O produto do brinde informado não existe.',
            'validade.after_or_equal' => 'A validade não pode ser anterior a hoje.',
            'segmento_id.prohibited_unless' => 'Segmento só vale para o público logado.',
        ];
    }
}
