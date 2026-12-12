<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Sessão de Cliente polimórfica (ADR 0005): `{email, senha}` ou `{provedor, id_token}`.
 */
class ClienteSessionRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        if ($this->isSocial()) {
            return [
                'provedor' => 'required|string|in:google,apple',
                'id_token' => 'required|string|max:4096',
                // Apple: troca por refresh token, usado para revogar na exclusão de conta.
                'authorization_code' => 'nullable|string|max:1024',
            ];
        }

        return [
            // Sem `exists`: o erro de campo revelaria se o e-mail tem conta (#160).
            'email' => 'required|email',
            'senha' => 'required|string|min:8',
            'lembrar_senha' => 'sometimes|boolean',
        ];
    }

    public function isSocial(): bool
    {
        return $this->has('provedor');
    }

    protected function prepareForValidation()
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }
}
