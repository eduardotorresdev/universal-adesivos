<?php

namespace App\Services\Recomendacao;

use App\Enums\GatilhoRecomendacao;
use App\Enums\TipoRecomendacaoEvento;
use App\Models\Produto;
use App\Models\Recomendacao;
use App\Models\Usuario;
use App\Services\Catalogo\LiveProdutoLookup;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Collection;

/**
 * Motor puro de rank+rotação+supressão (ADR 0012 §4-7). Não grava eventos —
 * quem chama decide o que fazer com o resultado (RecomendacaoService grava
 * disparo/servida).
 */
class RecomendacaoRanker
{
    public function __construct(private LiveProdutoLookup $liveProdutoLookup, private CategoriaArvoreService $arvore)
    {
    }

    /**
     * @param  array<int>  $cartProdutoIds  ids brutos do carrinho (do payload, para exclusão)
     * @param  Collection<int,Produto>  $produtosCarrinho  produtos vivos do carrinho (categoria + nós de detalhe) para o score de similaridade
     * @param  Collection<int,Recomendacao>  $regrasAtivas  pool de regras ativas candidatas
     * @param  array<int>  $excluirAlem  ids fora do carrinho que também não se recomenda (o brinde ganho, #149)
     */
    public function avaliar(
        array $cartProdutoIds,
        Collection $produtosCarrinho,
        Collection $regrasAtivas,
        JanelaRecomendacao $janela,
        int $teto,
        int $supressaoK,
        int $pesoCategoria,
        ?Usuario $cliente = null,
        array $excluirAlem = [],
    ): RecomendacaoAvaliacaoResultado {
        $cartCategoriaIds = $produtosCarrinho->pluck('categoria_id')->filter()->unique()->values()->all();
        $cartOpcaoIds = $produtosCarrinho
            ->flatMap(fn (Produto $produto) => $this->detalhes($produto))
            ->unique()
            ->values()
            ->all();

        // Gatilho por categoria vale para a subárvore do nó (tipo principal + ancestrais, ADR 0022).
        // O score de similaridade (scoreSimilaridade) segue no tipo principal exato, de propósito: subárvore inteira daria o mesmo peso a tudo de um tipo.
        $cartNoIds = $regrasAtivas->contains(fn (Recomendacao $r) => $r->gatilho_tipo === GatilhoRecomendacao::Categoria)
            ? collect($this->arvore->nosDoTipoPrincipal($produtosCarrinho->pluck('id')->all()))->flatten()->unique()->values()->all()
            : [];

        // Gatilho por produto só olha produto vivo e visível (#118): id cru do payload vazaria exclusivo.
        $cartProdutoIdsVisiveis = $produtosCarrinho->pluck('id')->all();

        $disparo = $regrasAtivas
            ->filter(fn (Recomendacao $regra) => match ($regra->gatilho_tipo) {
                GatilhoRecomendacao::Global => true,
                GatilhoRecomendacao::Produto => in_array($regra->gatilho_produto_id, $cartProdutoIdsVisiveis, true),
                GatilhoRecomendacao::Categoria => in_array($regra->gatilho_categoria_id, $cartNoIds, true),
            })
            ->values();

        if ($disparo->isEmpty()) {
            return new RecomendacaoAvaliacaoResultado($disparo, collect());
        }

        // Gate de exclusividade (ADR 0015): pool de candidatas nunca inclui produto
        // exclusivo que `$cliente` não é elegível — filtrado na origem, não depois.
        $produtosRecomendados = $this->liveProdutoLookup->porIds(
            $disparo->pluck('produto_recomendado_id')->unique()->all(),
            $cliente,
        );

        $semExclusao = $disparo
            ->filter(fn (Recomendacao $regra) => ! in_array($regra->produto_recomendado_id, [...$cartProdutoIds, ...$excluirAlem], true))
            ->filter(fn (Recomendacao $regra) => $produtosRecomendados->has($regra->produto_recomendado_id))
            // Sem embalagem não há preço nem o que adicionar ao carrinho (#114), igual ao BrindeResolver.
            ->filter(fn (Recomendacao $regra) => $produtosRecomendados->get($regra->produto_recomendado_id)->Quantidades->isNotEmpty())
            ->values();

        $vistasSemConversaoPorProduto = $this->vistasSemConversaoPorProduto(
            $semExclusao->pluck('produto_recomendado_id')->unique()->values()->all(),
            $janela,
        );

        $candidatas = $semExclusao
            ->filter(fn (Recomendacao $regra) => ($vistasSemConversaoPorProduto[$regra->produto_recomendado_id] ?? 0) < $supressaoK)
            ->values();

        $seed = $janela->seedPara($cartProdutoIds);

        $ranqueadas = $candidatas->map(fn (Recomendacao $regra) => [
            'regra' => $regra,
            'chave' => $this->chaveDeRank($regra, $produtosRecomendados->get($regra->produto_recomendado_id), $cartCategoriaIds, $cartOpcaoIds, $pesoCategoria, $seed),
        ]);

        $servidas = $ranqueadas
            ->groupBy(fn (array $item) => $item['regra']->produto_recomendado_id)
            ->map(fn (Collection $grupo) => $grupo->sort(fn (array $a, array $b) => $this->compararChaves($a['chave'], $b['chave']))->first())
            ->sort(fn (array $a, array $b) => $this->compararChaves($a['chave'], $b['chave']))
            ->take($teto)
            ->pluck('regra')
            ->each(fn (Recomendacao $regra) => $regra->setRelation('produtoRecomendado', $produtosRecomendados->get($regra->produto_recomendado_id)))
            ->values();

        return new RecomendacaoAvaliacaoResultado($disparo, $servidas);
    }

    private function chaveDeRank(
        Recomendacao $regra,
        Produto $produtoRecomendado,
        array $cartCategoriaIds,
        array $cartOpcaoIds,
        int $pesoCategoria,
        string $seed,
    ): array {
        $scoreSim = $this->scoreSimilaridade($produtoRecomendado, $cartCategoriaIds, $cartOpcaoIds, $pesoCategoria);
        $forcaGatilho = match ($regra->gatilho_tipo) {
            GatilhoRecomendacao::Produto => 3,
            GatilhoRecomendacao::Categoria => 2,
            GatilhoRecomendacao::Global => 1,
        };
        $tiebreak = crc32($seed.$regra->produto_recomendado_id);

        return [$scoreSim, $forcaGatilho, $regra->prioridade, $tiebreak];
    }

    private function scoreSimilaridade(Produto $produto, array $cartCategoriaIds, array $cartOpcaoIds, int $pesoCategoria): int
    {
        $scoreCategoria = in_array($produto->categoria_id, $cartCategoriaIds, true) ? $pesoCategoria : 0;
        $opcoesPartilhadas = $this->detalhes($produto)->intersect($cartOpcaoIds)->count();

        return $scoreCategoria + $opcoesPartilhadas;
    }

    /**
     * chave = [scoreSim, forcaGatilho, prioridade, tiebreak]. Desempate: os três
     * primeiros desc, tiebreak (crc32) asc.
     */
    private function compararChaves(array $a, array $b): int
    {
        return ($b[0] <=> $a[0])
            ?: ($b[1] <=> $a[1])
            ?: ($b[2] <=> $a[2])
            ?: ($a[3] <=> $b[3]);
    }

    /**
     * Conta vista-sem-conversão por produto_recomendado_id numa única agregação
     * (2 queries no total, não por candidata — a supressão roda a cada consulta
     * do endpoint público). Produto com conversão na janela conta 0 (D5).
     *
     * @param  array<int>  $produtoIds
     * @return array<int,int>
     */
    private function vistasSemConversaoPorProduto(array $produtoIds, JanelaRecomendacao $janela): array
    {
        if (empty($produtoIds)) {
            return [];
        }

        $convertidos = $janela->eventosQuery()
            ->where('tipo', TipoRecomendacaoEvento::Conversao)
            ->whereIn('produto_recomendado_id', $produtoIds)
            ->pluck('produto_recomendado_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $vistasPorProduto = $janela->eventosQuery()
            ->where('tipo', TipoRecomendacaoEvento::Vista)
            ->whereIn('produto_recomendado_id', $produtoIds)
            ->selectRaw('produto_recomendado_id, count(*) as total')
            ->groupBy('produto_recomendado_id')
            ->get()
            ->mapWithKeys(fn ($linha) => [(int) $linha->produto_recomendado_id => (int) $linha->total]);

        return collect($produtoIds)
            ->mapWithKeys(fn ($id) => [
                (int) $id => in_array((int) $id, $convertidos, true) ? 0 : ($vistasPorProduto[(int) $id] ?? 0),
            ])
            ->all();
    }

    /** Nós de detalhe do produto (moto, cilindrada, ano, cor...: tudo menos tipo e o vínculo `legado`) para a similaridade. */
    private function detalhes(Produto $produto): \Illuminate\Support\Collection
    {
        return $produto->Nos->filter(fn ($n) => $n->grupo !== \App\Models\Categoria::GRUPO_TIPO && $n->pivot->origem !== 'legado')->pluck('id');
    }
}
