<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class BrindeImpressaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'brinde_id' => 'required|integer|exists:brindes,id',
            'device_id' => 'nullable|string|max:191',
        ];
    }
}
