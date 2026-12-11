<?php

namespace App\Http\Requests\Api;

use App\Models\Categoria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoriaRequest extends FormRequest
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
        $id = request()->route('id');
        $pai = $this->input('parent_id');

        return [
            'status_id' => 'required|in:1,2',
            'foto_id' => 'required|integer|exists:fotos,id',
            'title' => [
                'required', 'string',
                // Título único por pai entre nós `tipo` não apagados. O SLUG, porém, é único entre todos os tipos
                // (CategoriasController::store), porque o site resolve /categorias/{slug} sem pai: o mesmo título
                // sob pais diferentes é barrado lá (422). Por (grupo, pai) só na Fase 3, com a árvore de moto.
                Rule::unique('categorias', 'title')
                    ->where('grupo', Categoria::GRUPO_TIPO)
                    ->where(fn ($q) => $pai ? $q->where('parent_id', $pai) : $q->whereNull('parent_id'))
                    ->whereNull('deleted_at')
                    ->ignore($id),
            ],
            'ordem' => 'nullable|integer',
            'parent_id' => ['nullable', 'integer', Categoria::regraExiste(), $this->regraDoPai($id !== null ? (int) $id : null)],
        ];
    }

    /** No máximo 2 níveis: o pai é de 1º nível, não é a própria categoria e (se já tem filhas) ela não ganha pai. */
    private function regraDoPai(?int $id): \Closure
    {
        return function ($attribute, $value, $fail) use ($id) {
            if ($value === null) {
                return;
            }

            if ($id !== null && (int) $value === $id) {
                return $fail('A categoria não pode ser pai de si mesma.');
            }

            if (Categoria::whereKey($value)->whereNotNull('parent_id')->exists()) {
                return $fail('A categoria pai precisa ser de 1º nível (no máximo 2 níveis).');
            }

            if ($id !== null && Categoria::withoutGlobalScope('grupo')->where('parent_id', $id)->exists()) {
                $fail('Uma categoria que já tem filhas não pode ter pai.');
            }
        };
    }
}
