<?php

namespace App\Services\Recomendacao;

use App\Enums\TipoRecomendacaoEvento;
use App\Models\Carrinho;
use App\Models\Produto;
use App\Models\Recomendacao;
use App\Models\RecomendacaoEvento;
use App\Models\Usuario;
use App\Services\CartReconciler;
use App\Services\Catalogo\LiveProdutoLookup;

/**
 * Orquestra o motor público de recomendação: chama o ranker, grava disparo/servida
 * e resolve a conversão (add-to-cart/checkout). Ponto único usado pelos endpoints
 * e pelos hooks de conversão (ADR 0012).
 */
class RecomendacaoService
{
    public function __construct(
        private RecomendacaoRanker $ranker,
        private LiveProdutoLookup $liveProdutoLookup,
        private CartReconciler $cartReconciler,
    ) {
    }

    /**
     * @param  array<int>  $produtoIds  ids do carrinho enviados pelo cliente
     * @return array<int,array{recomendacao_id:int,produto:array}>
     */
    public function recomendarParaCarrinho(array $produtoIds, ?Usuario $usuario, ?string $deviceId): array
    {
        $carrinhoId = $usuario ? Carrinho::resolverAbertoPara($usuario->id)->id : null;
        $janela = $carrinhoId !== null
            ? JanelaRecomendacao::paraCarrinho($carrinhoId)
            : JanelaRecomendacao::paraConvidado($deviceId);

        // Gate de exclusividade também na ENTRADA do ranking (ADR 0015): item
        // exclusivo não-elegível no payload do carrinho não influencia o scoring
        // (categoria/opções compartilhadas) nem os gatilhos por similaridade.
        $produtosCarrinho = $this->liveProdutoLookup->porIds($produtoIds, $usuario)->values();
        $regrasAtivas = Recomendacao::ativas()->paraUsuario($usuario)->get();

        $config = config('recomendacao');

        $resultado = $this->ranker->avaliar(
            $produtoIds,
            $produtosCarrinho,
            $regrasAtivas,
            $janela,
            (int) $config['teto_n'],
            (int) $config['supressao_k'],
            (int) $config['peso_categoria'],
            $usuario,
            $this->brindeGanhoNoCarrinho($usuario),
        );

        $this->gravarDisparoEServida($resultado, $usuario, $deviceId, $carrinhoId);

        return $resultado->servidas
            ->map(fn (Recomendacao $regra) => [
                'recomendacao_id' => $regra->id,
                'produto' => $this->serializarProduto($regra->produtoRecomendado),
            ])
            ->values()
            ->all();
    }

    /**
     * Produto do brinde que o carrinho do logado já ganhou (#149): não se sugere comprar o que vem de graça.
     * Mesmo cálculo do GET /carrinhos, sem telemetria. O convidado não tem carrinho no servidor: o app filtra.
     *
     * @return array<int>
     */
    private function brindeGanhoNoCarrinho(?Usuario $usuario): array
    {
        if (! $usuario) {
            return [];
        }
        $brinde = $this->cartReconciler->view(Carrinho::resolverAbertoPara($usuario->id))['brinde'] ?? null;

        return $brinde ? [$brinde['produto']->id] : [];
    }

    public function registrarImpressao(int $recomendacaoId, int $produtoRecomendadoId, ?Usuario $usuario, ?string $deviceId): void
    {
        $carrinhoId = $usuario ? Carrinho::resolverAbertoPara($usuario->id)->id : null;

        RecomendacaoEvento::create([
            'tipo' => TipoRecomendacaoEvento::Vista,
            'recomendacao_id' => $recomendacaoId,
            'produto_recomendado_id' => $produtoRecomendadoId,
            'usuario_id' => $usuario?->id,
            'device_id' => $deviceId,
            'carrinho_id' => $carrinhoId,
        ]);
    }

    /**
     * Conversão (D7): se houver uma `servida` recente na janela para este produto,
     * atribui a recomendação (o chamador usa `->recomendacao_id`). O evento
     * `conversao` em si só é gravado uma vez por par na janela (idempotente —
     * não duplica métrica de funil); chamadas subsequentes para o mesmo par ainda
     * retornam a atribuição (instância não persistida), pois duas linhas do mesmo
     * produto num único checkout devem ambas herdar o `recomendacao_id`. Retorna
     * null se não havia `servida` aplicável.
     */
    public function registrarConversaoSeServida(int $produtoId, ?Usuario $usuario, ?string $deviceId, ?int $carrinhoId): ?RecomendacaoEvento
    {
        if ($carrinhoId === null && $deviceId === null) {
            return null;
        }

        $janela = $carrinhoId !== null
            ? JanelaRecomendacao::paraCarrinho($carrinhoId)
            : JanelaRecomendacao::paraConvidado($deviceId);

        $servida = $janela->eventosQuery()
            ->where('produto_recomendado_id', $produtoId)
            ->where('tipo', TipoRecomendacaoEvento::Servida)
            ->latest('id')
            ->first();

        if (! $servida) {
            return null;
        }

        $jaConvertida = $janela->eventosQuery()
            ->where('produto_recomendado_id', $produtoId)
            ->where('tipo', TipoRecomendacaoEvento::Conversao)
            ->exists();

        if ($jaConvertida) {
            return new RecomendacaoEvento(['recomendacao_id' => $servida->recomendacao_id]);
        }

        return RecomendacaoEvento::create([
            'tipo' => TipoRecomendacaoEvento::Conversao,
            'recomendacao_id' => $servida->recomendacao_id,
            'produto_recomendado_id' => $produtoId,
            'usuario_id' => $usuario?->id,
            'device_id' => $deviceId,
            'carrinho_id' => $carrinhoId,
        ]);
    }

    private function gravarDisparoEServida(RecomendacaoAvaliacaoResultado $resultado, ?Usuario $usuario, ?string $deviceId, ?int $carrinhoId): void
    {
        $base = [
            'usuario_id' => $usuario?->id,
            'device_id' => $deviceId,
            'carrinho_id' => $carrinhoId,
        ];

        foreach ($resultado->disparo as $regra) {
            RecomendacaoEvento::create(array_merge($base, [
                'tipo' => TipoRecomendacaoEvento::Disparo,
                'recomendacao_id' => $regra->id,
                'produto_recomendado_id' => $regra->produto_recomendado_id,
            ]));
        }

        foreach ($resultado->servidas as $regra) {
            RecomendacaoEvento::create(array_merge($base, [
                'tipo' => TipoRecomendacaoEvento::Servida,
                'recomendacao_id' => $regra->id,
                'produto_recomendado_id' => $regra->produto_recomendado_id,
            ]));
        }
    }

    /**
     * Shape explícito do card (espelha o catálogo) — não expõe o model cru, para
     * não vazar campo interno se o shape do card divergir do catálogo no futuro.
     */
    private function serializarProduto(Produto $produto): array
    {
        return [
            'id' => $produto->id,
            'title' => $produto->title,
            'categoria_id' => $produto->categoria_id,
            'categoria' => $produto->Categoria,
            'fotos' => $produto->Fotos,
            'quantidades' => $produto->Quantidades,
            'exclusivo' => $produto->exclusivo,
        ];
    }
}
