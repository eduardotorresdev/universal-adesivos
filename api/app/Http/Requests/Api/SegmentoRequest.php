<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class SegmentoRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        // No cadastro, ativo é opcional e default true. Na edição o valor
        // enviado (inclusive false) é respeitado; ausência não força true.
        if ($this->isMethod('post') && ! $this->has('ativo')) {
            $this->merge(['ativo' => true]);
        }
    }

    public function rules()
    {
        // nome não é único: a identidade do Segmento é o id (ADR 0015).
        return [
            'nome' => ['required', 'string', 'max:255'],
            'ativo' => ['sometimes', 'boolean'],
        ];
    }
}
