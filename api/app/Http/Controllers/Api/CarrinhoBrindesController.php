<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BrindeImpressaoRequest;
use App\Services\Brinde\BrindeEventoRecorder;
use Illuminate\Http\JsonResponse;

/**
 * Impressão (`vista`) do brinde, aninhada sob carrinho e pública (guest+logado via
 * sanctum opcional) — espelha `carrinhos/recomendacoes/impressoes` (#95). O POST a
 * partir da barra real do app é #90; aqui entregamos só o contrato server-side.
 */
class CarrinhoBrindesController extends Controller
{
    public function __construct(private BrindeEventoRecorder $recorder)
    {
    }

    public function impressoes(BrindeImpressaoRequest $request): JsonResponse
    {
        $dados = $request->validated();

        $this->recorder->registrarVista(
            (int) $dados['brinde_id'],
            $request->user('sanctum'),
            $dados['device_id'] ?? null,
        );

        return response()->json(null, 204);
    }
}
