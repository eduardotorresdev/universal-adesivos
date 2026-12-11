<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RecomendacaoConsultaRequest;
use App\Http\Requests\Api\RecomendacaoImpressaoRequest;
use App\Services\Recomendacao\RecomendacaoService;
use Illuminate\Http\JsonResponse;

/**
 * Motor público de recomendação, aninhado sob carrinho (ADR 0012, emenda de rota):
 * público (guest+logado via sanctum opcional), lado a lado com carrinhos/validacoes.
 */
class CarrinhoRecomendacoesController extends Controller
{
    public function __construct(private RecomendacaoService $recomendacoes)
    {
    }

    public function store(RecomendacaoConsultaRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $produtoIds = collect($dados['produtos'])->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $recomendacoes = $this->recomendacoes->recomendarParaCarrinho(
            $produtoIds,
            $request->user('sanctum'),
            $dados['device_id'] ?? null,
        );

        return response()->json([
            'recomendacoes' => collect($recomendacoes)->values(),
        ]);
    }

    public function impressoes(RecomendacaoImpressaoRequest $request): JsonResponse
    {
        $dados = $request->validated();

        $this->recomendacoes->registrarImpressao(
            (int) $dados['recomendacao_id'],
            (int) $dados['produto_recomendado_id'],
            $request->user('sanctum'),
            $dados['device_id'] ?? null,
        );

        return response()->json(null, 204);
    }
}
