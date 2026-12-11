<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class PedidoRequest extends FormRequest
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

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        $isGuest = $this->user('sanctum') === null;

        return [
            'observacoes' => 'nullable|string',
            'nome' => $isGuest ? 'required|string' : 'nullable|string',
            'telefone' => $isGuest ? 'required|string' : 'nullable|string',
            // Opt-in de WhatsApp do convidado (ADR 0016 §5) — vira uma linha de
            // consentimento(whatsapp, optin, checkout) quando verdadeiro.
            'optin_whatsapp' => 'nullable|boolean',
            'produtos' => 'required|array|min:1|max:100',
            'produtos.*.id' => 'required|integer',
            'produtos.*.quantidade' => 'required|integer|min:1',
            'produtos.*.quantidade_produto' => 'required',
            'produtos.*.variacoes' => 'nullable|array|max:200',
            'produtos.*.variacoes.*.opcoes' => 'nullable|array|max:3',
            'produtos.*.variacoes.*.quantidade' => 'nullable|integer|max:9999',
            'produtos.*.quantidade_produto.id' => 'required|integer',
            'cupom_codigo' => 'nullable|string|max:32',
            'device_id' => 'nullable|string|max:191',
        ];
    }
}
