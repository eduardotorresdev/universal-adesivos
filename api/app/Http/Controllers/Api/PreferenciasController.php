<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Consentimento;
use App\Models\Preferencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Grava a resposta do onboarding do app. Público com auth opcional
 * (`$request->user('sanctum')`), como `dispositivos/tokens`: o convidado é
 * identificado pelo `dispositivo_id`; o Cliente logado também ganha o
 * Consentimento de WhatsApp (ADR 0016 §5), na mesma transação.
 *
 * `interesses` são slugs do filtro `tipo_produto` (a mesma abstração do filtro do
 * catálogo). `categoria_ids` segue aceito só para versões antigas do app.
 */
class PreferenciasController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'dispositivo_id' => ['nullable', 'string', 'max:64'],
            'categoria_ids' => ['sometimes', 'array'],
            'categoria_ids.*' => ['integer'],
            'interesses' => ['sometimes', 'array'],
            'interesses.*' => ['string', Rule::in($this->tiposProduto())],
            'optin_whatsapp' => ['required', 'boolean'],
            'origem' => ['required', 'string', 'max:50'],
        ]);

        $usuario = $request->user('sanctum');

        if (! $usuario && empty($dados['dispositivo_id'])) {
            return response()->json([
                'message' => 'Informe o dispositivo_id.',
                'errors' => ['dispositivo_id' => ['Informe o dispositivo_id.']],
            ], 422);
        }

        $preferencia = DB::transaction(function () use ($dados, $usuario) {
            $preferencia = Preferencia::create([
                'usuario_id' => $usuario?->id,
                'dispositivo_id' => $dados['dispositivo_id'] ?? null,
                'categoria_ids' => array_values(array_unique($dados['categoria_ids'] ?? [])),
                'interesses' => array_values(array_unique($dados['interesses'] ?? [])),
                'optin_whatsapp' => $dados['optin_whatsapp'],
                'origem' => $dados['origem'],
            ]);

            if ($usuario) {
                Consentimento::create([
                    'usuario_id' => $usuario->id,
                    'canal' => 'whatsapp',
                    'acao' => $dados['optin_whatsapp'] ? 'optin' : 'optout',
                    'origem' => $dados['origem'],
                ]);
            }

            return $preferencia;
        });

        return response()->json([
            'data' => $preferencia->only(['id', 'usuario_id', 'categoria_ids', 'interesses', 'optin_whatsapp', 'origem']),
        ], 201);
    }

    /** Slugs das categorias de 1º nível (inclui inativas: o onboarding não pode quebrar por um tipo ainda vazio) (o "Tipo de produto" do app). */
    private function tiposProduto(): array
    {
        return Categoria::query()->whereNull('parent_id')->pluck('slug')->all();
    }
}
