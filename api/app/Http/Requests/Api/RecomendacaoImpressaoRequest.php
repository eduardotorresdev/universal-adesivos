<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecomendacaoImpressaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'recomendacao_id' => 'required|integer|exists:recomendacoes,id',
            // Também exige que o produto pertença de fato a essa recomendacao —
            // sem isso, um par arbitrário (mas individualmente válido) poderia
            // forjar `vista` e forçar a supressão de qualquer produto.
            'produto_recomendado_id' => [
                'required',
                'integer',
                Rule::exists('recomendacoes', 'produto_recomendado_id')->where('id', $this->input('recomendacao_id')),
            ],
            'device_id' => 'nullable|string|max:191',
        ];
    }
}
