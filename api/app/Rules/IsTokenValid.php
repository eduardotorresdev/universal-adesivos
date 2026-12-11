<?php

namespace App\Rules;

use App\Models\UsuarioToken;
use Illuminate\Contracts\Validation\Rule;

class IsTokenValid implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $usuarioToken = UsuarioToken::where('token', $value)->first();

        if ($usuarioToken === null || $usuarioToken->is_valid === false) {
            return false;
        }

        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'A atualização de senha não é válida ou já se encontra expirada';
    }
}
