<?php

namespace App\Http\Requests\Api;

use App\Enums\TipoCupom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CupomRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        if ($this->has('codigo')) {
            $this->merge([
                'codigo' => strtoupper(preg_replace('/\s+/', '', (string) $this->input('codigo'))),
            ]);
        }
    }

    public function rules()
    {
        $id = $this->route('id');
        $isPercent = $this->input('tipo') === TipoCupom::Percent->value;

        return [
            'codigo' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Z0-9]+$/',
                Rule::unique('cupons', 'codigo')->ignore($id)->whereNull('deleted_at'),
            ],
            'tipo' => ['required', Rule::enum(TipoCupom::class)],
            'valor' => $isPercent
                ? ['required', 'integer', 'min:1', 'max:100']
                : ['required', 'numeric', 'gt:0'],
            'ativo' => ['sometimes', 'boolean'],
            'validade' => ['nullable', 'date'],
            'valor_minimo' => ['nullable', 'numeric', 'min:0'],
            'usos_por_cliente' => ['nullable', 'integer', 'min:1'],
            'usos_totais' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages()
    {
        return [
            'codigo.regex' => 'O código deve conter apenas letras e números.',
            'valor.max' => 'Cupons percentuais aceitam no máximo 100%.',
            'valor.integer' => 'Cupons percentuais aceitam apenas valor inteiro.',
            'valor.gt' => 'O valor do cupom deve ser maior que zero.',
        ];
    }
}
