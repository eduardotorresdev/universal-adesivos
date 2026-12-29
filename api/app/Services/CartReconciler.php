<?php

namespace App\Services;

use App\Models\Carrinho;
use App\Models\Produto;
use App\Models\QuantidadeProduto;
use App\Models\QuantidadeTipo;
use App\Models\Usuario;
use App\Services\Brinde\BrindeEventoRecorder;
use App\Services\Brinde\BrindeResolver;
use App\Services\Catalogo\LiveProdutoLookup;
use App\Services\Cupom\CupomInvalidoException;
use App\Services\Cupom\CupomResolver;
use App\Support\CatalogoIos;
use App\Support\Variacoes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reconcilia o carrinho server-side com o catálogo vivo.
 *
 * Por que existe: ProdutosController::update() deleta+recria TODAS as embalagens
 * do produto a cada edição, então o quantidade_produto_id guardado na linha vira
 * órfão em qualquer edição. A reconciliação remapeia a linha por valor (snapshot
 * quantidade_embalagem + quantidade_tipo_id), de forma silenciosa, e só sinaliza
 * (`embalagem_alterada`) quando o pacote escolhido sumiu de fato. Produto morto é
 * ocultado. Ver docs/adr/0009.
 */
class CartReconciler
{
    public function __construct(
        private CupomResolver $cupomResolver,
        private BrindeResolver $brindeResolver,
        private LiveProdutoLookup $liveProdutoLookup,
        private BrindeEventoRecorder $brindeEventoRecorder,
    ) {
    }

    /**
     * Visão curada do carrinho (read-only quanto a itens — NUNCA grava; exceção:
     * cupom persistido que ficou inválido é derrubado aqui mesmo — auto-cura estilo
     * ADR 0009, ver ADR 0010). Ver docs/adr/0009.
     *
     * `$registrarBrindeTelemetria` liga a gravação de `disparo`/`servida` do funil do
     * Brinde (#95). Só o `GET /carrinhos` (superfície que mostra o carrinho) opta por
     * ele; os demais chamadores de `view()` (add/edição de item, cupom — que chama
     * `view()` 2×, sync) usam o default `false` p/ não inflar a telemetria com
     * operações que não são uma impressão do carrinho.
     *
     * @return array{id:int,status:string,updated_at:mixed,itens:array,totais:array,cupom:?array,tem_alteracoes:bool}
     */
    public function view(Carrinho $carrinho, bool $registrarBrindeTelemetria = false): array
    {
        $itens = $carrinho->Itens()->get();
        $produtos = $this->liveProdutos($itens->pluck('produto_id')->all(), $carrinho->Usuario);
        $tipos = $this->tiposPorId($itens->pluck('quantidade_tipo_id')->all());

        $linhas = [];
        $temAlteracoes = false;

        foreach ($itens as $item) {
            $produto = $produtos->get($item->produto_id);

            if (! $produto) {
                continue; // produto morto/soft-deleted/exclusivo perdido → oculto (silencioso, ADR 0009/0015)
            }

            $res = $this->resolveEmbalagem(
                $produto,
                $item->quantidade_produto_id,
                $item->quantidade_embalagem,
                $item->quantidade_tipo_id,
            );

            if (! $res['quantidade']) {
                continue; // produto sem embalagem viva → não dá pra precificar
            }

            $alteracao = null;
            if ($res['changed']) {
                $temAlteracoes = true;
                $alteracao = [
                    'tipo' => 'embalagem_alterada',
                    'embalagem_anterior' => [
                        'quantidade' => $item->quantidade_embalagem,
                        'quantidade_tipo' => $item->quantidade_tipo_id,
                        'label' => $this->embalagemLabel(
                            $item->quantidade_embalagem,
                            $tipos->get($item->quantidade_tipo_id),
                        ),
                    ],
                    'embalagem' => $this->serializeQuantidade($res['quantidade']),
                    'available_quantidades' => $produto->Quantidades
                        ->map(fn ($q) => $this->serializeQuantidade($q))
                        ->values()
                        ->all(),
                ];
            }

            // Variações (#180): combinação que saiu do produto some do detalhamento
            // e a quantidade acompanha a soma do que sobrou.
            $variacoes = Variacoes::normalizar($produto, $item->variacoes);

            $linhas[] = [
                'produto' => $produto,
                'quantidade' => $variacoes ? Variacoes::total($variacoes) : $item->quantidade,
                'variacoes' => $variacoes,
                'embalagem' => $this->serializeQuantidade($res['quantidade']),
                'alteracao' => $alteracao,
            ];
        }

        $totais = $this->totais($linhas);
        // Com item escondido no iPhone o subtotal é parcial: cupom abaixo do mínimo não se aplica, mas fica no carrinho.
        $cupomResumo = $this->resolveCupomParaView(
            $carrinho,
            $totais['subtotal'],
            manter: (bool) CatalogoIos::ocultosEntre($itens->pluck('produto_id')),
        );
        // Brinde lê o subtotal BRUTO (antes do desconto do cupom) — cupom não derruba
        // o carrinho abaixo da meta do brinde. Ver ADR 0011 §3.
        $brindeResultado = $this->brindeResolver->avaliar(
            $this->linhasParaBrinde($linhas),
            $totais['subtotal'],
            $carrinho->Usuario,
        );

        if ($registrarBrindeTelemetria) {
            $this->brindeEventoRecorder->registrarDeriveDoCarrinho(
                $brindeResultado['batidas'],
                $brindeResultado['ganho'],
                $carrinho->Usuario,
                null,
                $carrinho->id,
            );
        }

        return [
            'id' => $carrinho->id,
            'status' => $carrinho->status,
            'updated_at' => $carrinho->updated_at,
            'itens' => $linhas,
            'totais' => array_merge($totais, [
                'desconto' => $cupomResumo['desconto'],
                'total' => max(0.0, round($totais['subtotal'] - $cupomResumo['desconto'], 2)),
                'proximo_brinde' => $brindeResultado['proximo'],
                'brinde_ja_ganho_no_mes' => $brindeResultado['ja_ganho_no_mes'],
            ]),
            'cupom' => $cupomResumo['cupom'],
            'brinde' => $brindeResultado['ganho']?->toArray(),
            'tem_alteracoes' => $temAlteracoes,
        ];
    }

    /**
     * Converte as linhas já reconciliadas do carrinho para a forma que o
     * BrindeResolver espera. Espelha PedidosController::linhasParaBrinde — a
     * mesma forma de saída, mas a partir de uma fonte diferente (linhas do
     * carrinho já reconciliadas, não o payload de checkout).
     */
    private function linhasParaBrinde(array $linhas): Collection
    {
        return collect($linhas)->map(fn (array $linha) => [
            'produto' => $linha['produto'],
            'quantidade' => $linha['quantidade'],
            'price' => (float) $linha['embalagem']['price'],
            'categoria_id' => $linha['produto']->categoria_id,
        ]);
    }

    /**
     * Revalida o cupom persistido no carrinho contra o subtotal/identidade atuais.
     * Inválido → derruba (zera cupom_codigo/cupom_id) e devolve sem desconto.
     */
    private function resolveCupomParaView(Carrinho $carrinho, float $subtotal, bool $manter): array
    {
        if (! $carrinho->cupom_codigo) {
            return ['cupom' => null, 'desconto' => 0.0];
        }

        try {
            $resolved = $this->cupomResolver->resolve($carrinho->cupom_codigo, $subtotal, $carrinho->Usuario);

            return [
                'cupom' => ['codigo' => $resolved->cupom->codigo, 'tipo' => $resolved->cupom->tipo->value],
                'desconto' => $resolved->desconto,
            ];
        } catch (CupomInvalidoException $e) {
            if (! $manter || $e->errorCode !== 'CUPOM_ABAIXO_MINIMO') {
                $carrinho->update(['cupom_codigo' => null, 'cupom_id' => null]);
            }

            return ['cupom' => null, 'desconto' => 0.0];
        }
    }

    /**
     * Persistência da cura (chamada em escritas/checkout, nunca no GET):
     * - poda linhas de produto morto (o escondido no iPhone não é morto: fica);
     * - atualiza o FK/snapshot de remapeamentos SILENCIOSOS (match por valor);
     * - NÃO mexe em linhas sinalizadas (fallback) — o sinal fica grudado até o
     *   usuário agir explicitamente naquela linha.
     */
    public function persist(Carrinho $carrinho): void
    {
        $itens = $carrinho->Itens()->get();
        $produtos = $this->liveProdutos($itens->pluck('produto_id')->all(), $carrinho->Usuario);
        $ocultos = CatalogoIos::ocultosEntre($itens->pluck('produto_id'));

        foreach ($itens as $item) {
            $produto = $produtos->get($item->produto_id);

            if (! $produto && in_array((int) $item->produto_id, $ocultos, true)) {
                continue;
            }

            if (! $produto) {
                // morto/soft-deleted/exclusivo perdido (ADR 0009/0015) → poda a linha.
                $item->delete();

                continue;
            }

            $res = $this->resolveEmbalagem(
                $produto,
                $item->quantidade_produto_id,
                $item->quantidade_embalagem,
                $item->quantidade_tipo_id,
            );

            // Só freshen quando o pacote foi reencontrado por valor (silencioso).
            // Sinalizados (changed) e produtos sem embalagem ficam intactos.
            if ($item->variacoes) {
                $variacoes = Variacoes::normalizar($produto, $item->variacoes);
                if ($variacoes !== $item->variacoes) {
                    $item->update([
                        'variacoes' => $variacoes,
                        'quantidade' => $variacoes ? Variacoes::total($variacoes) : $item->quantidade,
                    ]);
                }
            }

            if ($res['quantidade'] && ! $res['exact'] && $res['matched_snapshot']) {
                $item->update([
                    'quantidade_produto_id' => $res['quantidade']->id,
                    'quantidade_embalagem' => $res['quantidade']->quantidade,
                    'quantidade_tipo_id' => $res['quantidade']->quantidade_tipo_id,
                ]);
            }
        }
    }

    /**
     * Resolve a embalagem viva para um produto, dado o id escolhido e (opcional) o
     * snapshot de valor. Estratégia: match exato do FK → match por valor (snapshot)
     * → fallback no primeiro disponível.
     *
     * @return array{quantidade:?QuantidadeProduto,exact:bool,matched_snapshot:bool,changed:bool}
     */
    public function resolveEmbalagem(
        Produto $produto,
        ?int $chosenId,
        ?int $snapQuantidade = null,
        ?int $snapTipoId = null,
    ): array {
        $disponiveis = $produto->Quantidades;

        $exata = $chosenId ? $disponiveis->firstWhere('id', $chosenId) : null;
        if ($exata) {
            return ['quantidade' => $exata, 'exact' => true, 'matched_snapshot' => false, 'changed' => false];
        }

        if ($snapQuantidade !== null && $snapTipoId !== null) {
            $porValor = $disponiveis->first(
                fn ($q) => (int) $q->quantidade === (int) $snapQuantidade
                    && (int) $q->quantidade_tipo_id === (int) $snapTipoId,
            );
            if ($porValor) {
                return ['quantidade' => $porValor, 'exact' => false, 'matched_snapshot' => true, 'changed' => false];
            }
        }

        $fallback = $disponiveis->first();

        return [
            'quantidade' => $fallback,
            'exact' => false,
            'matched_snapshot' => false,
            'changed' => (bool) $fallback, // só sinaliza se conseguiu remapear
        ];
    }

    public function serializeQuantidade(QuantidadeProduto $quantidade): array
    {
        return [
            'id' => $quantidade->id,
            'prev_price' => $quantidade->prev_price,
            'price' => $quantidade->price,
            'quantidade' => $quantidade->quantidade,
            'quantidade_tipo' => $quantidade->quantidade_tipo_id,
            'label' => $quantidade->label,
        ];
    }

    /**
     * Produtos vivos (catálogo: ativos e de categoria ativa) e visíveis para
     * `$cliente` (gate de exclusividade, ADR 0015), com as relações da
     * serialização do catálogo, indexados por id.
     */
    public function liveProdutos(array $ids, Usuario|null|false $cliente = false): Collection
    {
        return $this->liveProdutoLookup->porIds($ids, $cliente);
    }

    private function tiposPorId(array $ids): Collection
    {
        if (empty($ids)) {
            return collect();
        }

        return QuantidadeTipo::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->get()
            ->keyBy('id');
    }

    private function totais(array $linhas): array
    {
        $subtotal = 0.0;
        $economia = 0.0;
        $quantidadeTotal = 0;

        foreach ($linhas as $linha) {
            $price = (float) $linha['embalagem']['price'];
            $prevPrice = $linha['embalagem']['prev_price'];
            $quantidade = (int) $linha['quantidade'];

            $subtotal += $price * $quantidade;
            if ($prevPrice !== null) {
                $economia += max(0, ((float) $prevPrice - $price) * $quantidade);
            }
            $quantidadeTotal += $quantidade;
        }

        return [
            'itens_count' => count($linhas),
            'quantidade_total' => $quantidadeTotal,
            'subtotal' => round($subtotal, 2),
            'economia' => round($economia, 2),
        ];
    }

    private function embalagemLabel(int $quantidade, ?QuantidadeTipo $tipo): ?string
    {
        if (! $tipo) {
            return null;
        }

        if ($quantidade === 1) {
            return $tipo->template;
        }

        return Str::replace('{n}', (string) $quantidade, $tipo->template_plural ?? '');
    }
}
