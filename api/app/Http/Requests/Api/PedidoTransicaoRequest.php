<?php

namespace App\Http\Requests\Api;

use App\Enums\PedidoStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class PedidoTransicaoRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user()?->tipo_id === 1;
    }

    public function rules()
    {
        return [
            'status' => ['required', new Enum(PedidoStatus::class)],
        ];
    }
}
