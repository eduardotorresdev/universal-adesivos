<?php

namespace App\Services\Brinde;

use App\Enums\CondicaoBrinde;
use App\Enums\PeriodoLimiteBrinde;
use App\Models\Brinde;
use App\Models\BrindeResgate;
use App\Models\Produto;
use App\Models\Usuario;
use App\Services\Catalogo\LiveProdutoLookup;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Collection;

/**
 * Fonte única de derivação de brinde — reutilizada pelo carrinho (view/auto-cura),
 * validacoes e checkout. Ver ADR 0011. Brinde NUNCA lança exceção: regra que não
 * qualifica simplesmente não entra.
 */
class BrindeResolver
{
    /** @var array<int, int[]> produto_id => nós do tipo principal (com ancestrais) da avaliação corrente */
    private array $nosDasLinhas = [];

    /** @var Collection<Brinde> regras fora só pelo limite mensal do cliente (dica "já ganhou este mês", #154) */
    private Collection $jaGanhasNoMes;

    public function __construct(private LiveProdutoLookup $liveProdutoLookup, private CategoriaArvoreService $arvore)
    {
    }

    /**
     * @param  Collection  $linhas  cada item: ['produto'=>Produto,'quantidade'=>int,'price'=>float] (a categoria sai do produto, pela árvore)
     * @param  ?int  $clienteId  quem conta p/ `limite_por_cliente`: usuario_id do logado ou id do
     *                           Contato (tipo 3) do convidado. Null (preview sem telefone) = não aplica.
     * @return array{ganho:?ResolvedBrinde,proximo:?array,batidas:Collection<Brinde>,ja_ganho_no_mes:?array}
     */
    public function avaliar(Collection $linhas, float $subtotalBruto, ?Usuario $user, ?int $clienteId = null): array
    {
        $this->jaGanhasNoMes = collect();
        $candidatas = $this->candidatas($user, $clienteId ?? $user?->id);
        // Nós do tipo principal das linhas: uma vez por avaliação, e só se alguma regra é por categoria.
        $this->nosDasLinhas = $candidatas->merge($this->jaGanhasNoMes)->contains(fn (Brinde $b) => $b->condicao_tipo === CondicaoBrinde::ValorCategoria)
            ? $this->arvore->nosDoTipoPrincipal($linhas->map(fn (array $linha) => $linha['produto']->id)->unique()->values()->all())
            : [];
        $batidas = $candidatas->filter(fn (Brinde $brinde) => $this->gatilhoBatido($brinde, $linhas, $subtotalBruto));

        $vencedora = $batidas
            ->sort(fn (Brinde $a, Brinde $b) => $this->compararConflito($a, $b))
            ->first();

        $ganho = $vencedora
            ? new ResolvedBrinde($vencedora, $vencedora->produtoBrinde, $vencedora->brinde_quantidade)
            : null;

        // `batidas` (candidatas cujo gatilho bateu) é exposto p/ a telemetria do funil
        // (#95): 1 `disparo` por regra batida, 1 `servida` p/ a vencedora (`ganho`).
        // Só amplia o retorno — nenhuma mudança de comportamento.
        return [
            'ganho' => $ganho,
            'proximo' => $this->proximoHint($candidatas, $batidas, $vencedora, $subtotalBruto),
            'batidas' => $batidas->values(),
            'ja_ganho_no_mes' => $ganho ? null : $this->jaGanhoNoMes($linhas, $subtotalBruto),
        ];
    }

    /**
     * Sem brinde no carrinho, a regra mensal que o cliente já ganhou este mês e que valeria aqui
     * (gatilho batido, ou por valor total, que viraria a dica "faltam R$ X"). A dica avisa o porquê.
     */
    private function jaGanhoNoMes(Collection $linhas, float $subtotalBruto): ?array
    {
        $brinde = $this->jaGanhasNoMes
            ->filter(fn (Brinde $b) => $b->condicao_tipo === CondicaoBrinde::ValorTotal || $this->gatilhoBatido($b, $linhas, $subtotalBruto))
            ->sort(fn (Brinde $a, Brinde $b) => $this->compararConflito($a, $b))
            ->first();

        return $brinde ? ['brinde_id' => $brinde->id, 'nome' => $brinde->nome, 'produto' => $brinde->produtoBrinde] : null;
    }

    /**
     * Candidatas: ativas/vigentes, público compatível com a identidade, produto-brinde
     * vivo (D4) e com embalagem viva, e dentro do teto (global ou por-cliente).
     */
    private function candidatas(?Usuario $user, ?int $clienteId): Collection
    {
        $brindes = Brinde::disponiveis()->paraUsuario($user)->get();

        if ($brindes->isEmpty()) {
            return $brindes;
        }

        // Gate de exclusividade (ADR 0015): um brinde configurado sobre produto
        // exclusivo só é candidato para quem é elegível a esse produto — evita
        // vazar a existência do produto via oferta de brinde.
        $produtosVivos = $this->liveProdutoLookup->porIds($brindes->pluck('brinde_produto_id')->all(), $user);

        return $brindes
            ->filter(fn (Brinde $brinde) => $produtosVivos->has($brinde->brinde_produto_id))
            ->each(fn (Brinde $brinde) => $brinde->setRelation('produtoBrinde', $produtosVivos->get($brinde->brinde_produto_id)))
            ->filter(fn (Brinde $brinde) => $brinde->produtoBrinde->Quantidades->isNotEmpty())
            ->filter(function (Brinde $brinde) use ($clienteId) {
                $dentro = $this->dentroDoTeto($brinde, $clienteId);
                if (! $dentro && $brinde->limite_por_cliente_periodo === PeriodoLimiteBrinde::Mes && $this->dentroDoTeto($brinde, null)) {
                    $this->jaGanhasNoMes->push($brinde);
                }

                return $dentro;
            })
            ->values();
    }

    /**
     * Limites independentes de público (ADR 0011 §6): total global e por cliente.
     * Resgate de pedido cancelado não conta. Com `limite_por_cliente_periodo = mes`, o por cliente
     * conta só os resgates do mês corrente de Brasília (#154). `$travar` = recontagem do checkout, com a
     * linha do brinde já travada: FOR UPDATE lê o valor atual, não o snapshot.
     */
    public function dentroDoTeto(Brinde $brinde, ?int $clienteId, bool $travar = false): bool
    {
        $resgates = fn () => BrindeResgate::where('brinde_id', $brinde->id)->naoCancelado()
            ->when($travar, fn ($q) => $q->lockForUpdate());

        if ($brinde->limite_total !== null && $resgates()->count() >= $brinde->limite_total) {
            return false;
        }

        if ($brinde->limite_por_cliente === null || $clienteId === null) {
            return true;
        }

        return $resgates()->where('usuario_id', $clienteId)
            ->when($brinde->limite_por_cliente_periodo === PeriodoLimiteBrinde::Mes, function ($q) {
                $inicio = today('America/Sao_Paulo')->startOfMonth();
                $q->where('created_at', '>=', $inicio->copy()->setTimezone(config('app.timezone')))
                    ->where('created_at', '<', $inicio->copy()->addMonth()->setTimezone(config('app.timezone')));
            })
            ->count() < $brinde->limite_por_cliente;
    }

    private function gatilhoBatido(Brinde $brinde, Collection $linhas, float $subtotalBruto): bool
    {
        return match ($brinde->condicao_tipo) {
            CondicaoBrinde::ValorTotal => $subtotalBruto >= (float) $brinde->condicao_valor,
            CondicaoBrinde::ValorCategoria => $this->somaCategoria($linhas, $brinde->condicao_categoria_id) >= (float) $brinde->condicao_valor,
            CondicaoBrinde::ProdutoGatilho => $this->quantidadeProduto($linhas, $brinde->condicao_produto_id) >= (int) $brinde->condicao_quantidade,
        };
    }

    /** A categoria da regra vale para a subárvore: conta a linha cujo tipo principal está nela (ADR 0022). */
    private function somaCategoria(Collection $linhas, ?int $categoriaId): float
    {
        return round((float) $linhas
            ->filter(fn (array $linha) => in_array($categoriaId, $this->nosDasLinhas[$linha['produto']->id] ?? [], true))
            ->sum(fn (array $linha) => $linha['price'] * $linha['quantidade']), 2);
    }

    private function quantidadeProduto(Collection $linhas, ?int $produtoId): int
    {
        return (int) $linhas
            ->filter(fn (array $linha) => $linha['produto']->id === $produtoId)
            ->sum('quantidade');
    }

    /**
     * Conflito (D3): maior prioridade → maior produtoBrinde.price×brinde_quantidade → menor id.
     */
    private function compararConflito(Brinde $a, Brinde $b): int
    {
        return ($b->prioridade <=> $a->prioridade)
            ?: ($this->valorBrinde($b) <=> $this->valorBrinde($a))
            ?: ($a->id <=> $b->id);
    }

    private function valorBrinde(Brinde $brinde): float
    {
        $embalagem = $this->primeiraEmbalagem($brinde->produtoBrinde);

        return $embalagem ? round((float) $embalagem->price * $brinde->brinde_quantidade, 2) : 0.0;
    }

    private function primeiraEmbalagem(Produto $produto)
    {
        return $produto->Quantidades->first();
    }

    /**
     * Hint (D1): entre as candidatas valor_total ainda não batidas, a de menor falta —
     * só as que, ao bater, ganhariam da vencedora atual (senão a dica promete o que não vem).
     */
    private function proximoHint(Collection $candidatas, Collection $batidas, ?Brinde $vencedora, float $subtotalBruto): ?array
    {
        $naoBatidas = $candidatas
            ->where('condicao_tipo', CondicaoBrinde::ValorTotal)
            ->reject(fn (Brinde $brinde) => $batidas->contains('id', $brinde->id))
            ->filter(fn (Brinde $brinde) => ! $vencedora || $this->compararConflito($brinde, $vencedora) < 0);

        $proxima = $naoBatidas
            ->sortBy(fn (Brinde $brinde) => (float) $brinde->condicao_valor - $subtotalBruto)
            ->first();

        if (! $proxima) {
            return null;
        }

        return [
            'brinde_id' => $proxima->id,
            'nome' => $proxima->nome,
            'meta' => (float) $proxima->condicao_valor,
            'falta' => round((float) $proxima->condicao_valor - $subtotalBruto, 2),
            'produto' => $proxima->produtoBrinde,
            'quantidade' => $proxima->brinde_quantidade,
        ];
    }
}
