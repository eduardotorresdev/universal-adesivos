<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CarrinhoItemUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantidade' => 'sometimes|integer|min:1',
            'variacoes' => 'sometimes|nullable|array|max:200',
            'variacoes.*.opcoes' => 'required|array|max:3',
            'variacoes.*.quantidade' => 'required|integer|min:1|max:9999',
            'quantidade_produto_id' => 'sometimes|integer|exists:quantidade_produtos,id',
        ];
    }
}
