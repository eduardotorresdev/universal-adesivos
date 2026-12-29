<?php

namespace App\Http\Requests\Api;

use App\Models\Categoria;
use Illuminate\Foundation\Http\FormRequest;

class ProdutoRequest extends FormRequest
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
        // Com variantes, `variacoes` é só a cópia derivada (grupo "Opção", rótulo de até 53 caracteres): o
        // servidor a recalcula e ignora o valor enviado, então não vale validar o formato antigo.
        $temVariantes = \App\Support\Variacoes::limparVariantes($this->input('variantes')) !== [];

        return [
            'fotos' => 'required|array',
            'fotos.*.id' => 'required|integer|exists:fotos,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status_id' => 'required|integer|in:1,2',
            'oculto_ios' => 'sometimes|boolean',
            'categoria_id' => ['required', 'integer', Categoria::regraExiste()],
            'quantidades' => 'required|array',
            // Variações (#180): grupos de opção, ex. Modelo [KS, ES] e Cor [Azul, Preto].
            'variacoes' => $temVariantes ? 'nullable|array' : 'nullable|array|max:'.\App\Support\Variacoes::MAX_GRUPOS,
            ...($temVariantes ? [] : [
                'variacoes.*.nome' => 'required|string|max:40',
                'variacoes.*.valores' => 'required|array|min:1|max:'.\App\Support\Variacoes::MAX_VALORES,
                'variacoes.*.valores.*' => 'required|string|max:40',
            ]),
            // Código próprio (ADR 0022): opcional e NÃO único (aviso no CMS, nunca erro).
            'codigo' => 'nullable|string|max:30',
            // Variantes (ADR 0022): versão + cor (nome e hex), até 5 cores distintas, todas opcionais.
            'variantes' => 'nullable|array|max:'.\App\Support\Variacoes::MAX_VALORES,
            'variantes.*.versao' => 'nullable|string|max:30',
            'variantes.*.cor' => 'nullable|array',
            'variantes.*.cor.nome' => 'nullable|string|max:20',
            'variantes.*.cor.hex' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'quantidades.0.quantidade_tipo_id' => 'required|integer|exists:quantidade_tipos,id',
            'quantidades.0.quantidade' => 'required|integer',
            'quantidades.0.prev_price' => ['nullable', 'regex:/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/'],
            'quantidades.0.price' => ['required', 'regex:/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/'],
            // `*`, não `1`: sem regra, a 3ª embalagem (criada em massa) sumia do `validated()` e era apagada ao salvar.
            'quantidades.*.quantidade_tipo_id' => 'nullable|integer|exists:quantidade_tipos,id',
            'quantidades.*.quantidade' => 'required_with:quantidade_tipo_id|integer',
            'quantidades.*.prev_price' => ['nullable', 'regex:/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/'],
            'quantidades.*.price' => ['required_with:quantidade_tipo_id', 'regex:/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $variantes = \App\Support\Variacoes::limparVariantes($this->input('variantes'));
            if (\App\Support\Variacoes::totalDeCores($variantes) > \App\Support\Variacoes::MAX_CORES) {
                $validator->errors()->add('variantes', 'Um produto pode ter no máximo '.\App\Support\Variacoes::MAX_CORES.' cores.');
            }
        });
    }
}
