<?php

namespace App\Http\Requests\Site;

use Illuminate\Foundation\Http\FormRequest;

class AlterarSenhaRequest extends FormRequest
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
            'senha_atual' => 'required|string',
            // `confirmed` já exige e compara `senha_confirmation` — sem regra
            // redundante para não duplicar a chave de erro.
            'senha' => 'required|string|min:8|confirmed',
        ];
    }
}
