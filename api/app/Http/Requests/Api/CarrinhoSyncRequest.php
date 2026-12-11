<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class CarrinhoSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Tolerante: produto/embalagem inexistente ou morto é filtrado no
        // controller (sem 422), não derruba o merge. Só o shape é validado.
        return [
            'itens' => 'present|array|max:100',
            'itens.*.produto_id' => 'required|integer',
            'itens.*.quantidade_produto_id' => 'required|integer',
            'itens.*.quantidade' => 'required|integer|min:1',
            'itens.*.variacoes' => 'nullable|array|max:200',
            'itens.*.variacoes.*.opcoes' => 'nullable|array|max:3',
            'itens.*.variacoes.*.quantidade' => 'nullable|integer|max:9999',
            'cupom_codigo' => 'nullable|string|max:32',
        ];
    }
}
