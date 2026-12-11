<?php

namespace App\Http\Requests\Site;

use App\Rules\Cep;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClienteRequest extends FormRequest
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

    protected function prepareForValidation()
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        $id = auth()->user()->id;

        return [
            'tipo_pessoa' => 'required|integer|in:1,2',
            'nome' => 'required|string',
            'email' => [
                'required',
                'email',
                // email_ativo (#159): normalizado e NULL para soft-deletado, então
                // um e-mail de conta excluída pode ser reusado.
                Rule::unique('usuarios', 'email_ativo')
                    ->where('tipo_id', 2)
                    ->ignore($id),
            ],
            'senha' => 'nullable|string|min:8|confirmed',
            'cpf_cnpj' => 'required|string',
            'rg_ie' => 'nullable|string',
            'contato' => 'nullable|string',
            'telefone' => 'nullable|string',
            'whatsapp' => 'nullable|string',
            'cep' => ['nullable', 'string', new Cep()],
            'logradouro' => 'required|string',
            'numero' => 'nullable|string',
            'bairro' => 'required|string',
            'complemento' => 'nullable|string',
            'cidade_id' => 'required|integer|exists:cidades,id',
        ];
    }
}
