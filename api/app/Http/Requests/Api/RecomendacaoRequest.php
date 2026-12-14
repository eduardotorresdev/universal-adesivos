<?php

namespace App\Http\Requests\Api;

use App\Enums\GatilhoRecomendacao;
use App\Enums\PublicoBrinde;
use App\Models\Categoria;
use App\Models\Recomendacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecomendacaoRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $tipo = $this->input('gatilho_tipo');

        $zeroOut = match ($tipo) {
            GatilhoRecomendacao::Produto->value => ['gatilho_categoria_id'],
            GatilhoRecomendacao::Categoria->value => ['gatilho_produto_id'],
            GatilhoRecomendacao::Global->value => ['gatilho_produto_id', 'gatilho_categoria_id'],
            default => [],
        };

        $this->merge(array_fill_keys($zeroOut, null));
    }

    public function rules()
    {
        return [
            'gatilho_tipo' => ['required', Rule::enum(GatilhoRecomendacao::class)],
            'gatilho_produto_id' => ['required_if:gatilho_tipo,produto', 'nullable', 'integer', 'exists:produtos,id'],
            'gatilho_categoria_id' => ['required_if:gatilho_tipo,categoria', 'nullable', 'integer', Categoria::regraExiste()],
            'produto_recomendado_id' => ['required', 'integer', 'exists:produtos,id', 'different:gatilho_produto_id'],
            'prioridade' => ['sometimes', 'integer', 'min:0'],
            'ativo' => ['sometimes', 'boolean'],
            'publico' => ['sometimes', Rule::enum(PublicoBrinde::class)],
            'validade' => ['sometimes', 'nullable', 'date', ...$this->regraValidadeFutura()],
            // Segmento só faz sentido para logado: convidado não está em roster nenhum (#121).
            'segmento_id' => ['sometimes', 'nullable', 'integer', Rule::exists('segmentos', 'id')->whereNull('deleted_at'), 'prohibited_unless:publico,logado'],
        ];
    }

    // Como no brinde: só barra data passada quando a validade muda (editar regra vencida sem tocar na data segue possível).
    private function regraValidadeFutura(): array
    {
        $id = $this->route('id');
        $atual = $id ? Recomendacao::find($id)?->validade?->toDateString() : null;

        if ($atual !== null && $atual === $this->input('validade')) {
            return [];
        }

        return ['after_or_equal:'.today('America/Sao_Paulo')->toDateString()];
    }

    public function messages()
    {
        return [
            'gatilho_produto_id.required_if' => 'Informe o produto gatilho para este tipo de recomendação.',
            'gatilho_categoria_id.required_if' => 'Informe a categoria gatilho para este tipo de recomendação.',
            'gatilho_produto_id.exists' => 'O produto gatilho informado não existe.',
            'gatilho_categoria_id.exists' => 'A categoria gatilho informada não existe.',
            'produto_recomendado_id.exists' => 'O produto recomendado informado não existe.',
            'validade.after_or_equal' => 'A validade não pode ser anterior a hoje.',
            'segmento_id.prohibited_unless' => 'Segmento só vale para o público logado.',
            'produto_recomendado_id.different' => 'O produto recomendado não pode ser o mesmo produto gatilho.',
        ];
    }
}
