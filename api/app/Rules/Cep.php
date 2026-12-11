<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class Cep implements Rule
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
        $cep = preg_replace('/[^0-9]/', '', $value);

        return preg_match('/^[0-9]{8}$/', $cep);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'O CEP inserido é inválido';
    }
}
