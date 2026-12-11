<?php

namespace App\Http\Requests\Api;

use App\Enums\GatilhoRecomendacao;
use App\Models\Categoria;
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
        ];
    }

    public function messages()
    {
        return [
            'gatilho_produto_id.required_if' => 'Informe o produto gatilho para este tipo de recomendação.',
            'gatilho_categoria_id.required_if' => 'Informe a categoria gatilho para este tipo de recomendação.',
            'gatilho_produto_id.exists' => 'O produto gatilho informado não existe.',
            'gatilho_categoria_id.exists' => 'A categoria gatilho informada não existe.',
            'produto_recomendado_id.exists' => 'O produto recomendado informado não existe.',
            'produto_recomendado_id.different' => 'O produto recomendado não pode ser o mesmo produto gatilho.',
        ];
    }
}
