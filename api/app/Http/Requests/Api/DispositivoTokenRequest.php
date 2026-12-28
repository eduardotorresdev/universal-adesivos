<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class DispositivoTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => 'required|string|max:255',
            'plataforma' => 'required|in:ios,android',
            // Só vem quando a pessoa mexe no interruptor; o registro do launch/login não muda o aceite.
            'ofertas' => 'sometimes|boolean',
        ];
    }
}
