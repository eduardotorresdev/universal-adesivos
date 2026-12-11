<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class RecomendacaoConsultaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'produtos' => 'required|array|min:1',
            'produtos.*.id' => 'required|integer',
            'device_id' => 'nullable|string|max:191',
        ];
    }
}
