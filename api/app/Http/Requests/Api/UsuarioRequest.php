<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UsuarioRequest extends FormRequest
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
        $usuario = auth()->user();
        $id = request()->route('id');
        $schema = [
            'nome' => 'required|string',
            'email' => [
                'required',
                'email',
                // email_ativo (#159): normalizado e NULL para soft-deletado, então
                // um e-mail de conta excluída pode ser reusado.
                Rule::unique('usuarios', 'email_ativo')
                    ->where('tipo_id', 1)
                    ->ignore($id),
            ],
        ];

        if ($usuario->id !== intval($id)) {
            $schema['cargo_id'] = 'required|exists:roles,id';
            $schema['status_id'] = 'required|in:1,2';
        }

        return $schema;
    }
}
