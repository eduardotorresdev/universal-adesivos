<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PedidoProdutoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'produto_id' => 'required|integer|exists:produtos,id',
            'quantidade' => 'required|integer',
            'quantidade_produto_id' => 'required|integer|exists:quantidade_produtos,id',
        ];
    }
}
