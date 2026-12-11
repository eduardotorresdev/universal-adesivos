<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CarrinhoItemStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'produto_id' => 'required|integer|exists:produtos,id',
            'quantidade_produto_id' => 'required|integer|exists:quantidade_produtos,id',
            'quantidade' => 'required|integer|min:1',
            'variacoes' => 'nullable|array|max:200',
            'variacoes.*.opcoes' => 'required|array|max:3',
            'variacoes.*.quantidade' => 'required|integer|min:1|max:9999',
        ];
    }
}
