<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Regra do preço em massa do CMS (#166), sem banco: agrupa as embalagens e monta o plano (o que muda e
 * quem fica de fora, e por quê). O dono simplificou: um preço absoluto por embalagem e, opcional, o
 * preço antigo (riscado, `prev_price`); sem ele o riscado é apagado. A prévia e a alteração usam o
 * mesmo plano, então a contagem da prévia é a que o POST confere (`esperado`).
 *
 * Com `criar`, quem não tem a embalagem escolhida mas vende a de 1 (mesma unidade) a ganha; quem só tem
 * outras (ex.: kit de 24) fica de fora. A criada entra nas mudanças com `price_antes` nulo.
 */
final class PrecoEmMassa
{
    public const MAXIMO = 999999.99; // double(8,2) de quantidade_produtos

    /**
     * Embalagem equivalente: quantidade efetiva + o que ela conta (`un`/`par`, o `unidade` do #157), não o
     * tipo: "Unidade" e "Embalagem com 1 unidade" são o mesmo "1 un." (achado em prod, #166). Acima de 1,
     * cartela e pacote são embalagens físicas diferentes (o app também os separa): `10-un-cartela`.
     */
    public static function chave(object $linha): string
    {
        $q = (int) $linha->quantidade;

        return "$q-{$linha->unidade}".($q > 1 ? '-'.self::nome($linha) : '');
    }

    /** Rótulo curto do grupo, o mesmo do seletor do app (#157): "1 un.", "1 par", "Pacote 10 un.", "Cartela 10 un.". */
    public static function rotulo(object $linha): string
    {
        $q = (int) $linha->quantidade;
        $conta = $linha->unidade === 'par' ? ($q > 1 ? 'pares' : 'par') : 'un.';

        return ($q > 1 ? Str::ucfirst(self::nome($linha)).' ' : '')."$q $conta";
    }

    /** A regra do `PackageSelector` do app: "cartela …" é cartela; o resto, pacote. */
    private static function nome(object $linha): string
    {
        return preg_match('/^cartela/i', (string) $linha->label) ? 'cartela' : 'pacote';
    }

    /**
     * Grupos de embalagem da seleção (os maiores primeiro), com quantos produtos têm cada um e quantos
     * têm riscado hoje (o CMS avisa que eles o perdem quando a alteração não é promocional).
     */
    public static function grupos(Collection $linhas): array
    {
        return $linhas->groupBy(fn ($l) => self::chave($l))
            ->map(fn (Collection $g, string $chave) => [
                'chave' => $chave,
                'label' => self::rotulo($g->first()),
                'produtos' => $g->pluck('produto_id')->unique()->count(),
                'com_riscado' => $g->whereNotNull('prev_price')->pluck('produto_id')->unique()->count(),
            ])
            ->sortByDesc('produtos')
            ->values()
            ->all();
    }

    /**
     * @param  int  $selecionados  produtos da seleção
     * @param  Collection  $linhas  embalagens (quantidade_produtos) dos produtos selecionados, com `label`
     * @return array{alterar: int, podem_criar: int, fora: array<string, int>, mudancas: list<array>}
     */
    public static function plano(int $selecionados, Collection $linhas, string $embalagem, float $preco, ?float $precoAntigo, bool $criar = false): array
    {
        $alvo = $linhas->filter(fn ($l) => self::chave($l) === $embalagem);
        $comAlvo = $alvo->pluck('produto_id')->unique();
        $fora = ['sem_embalagem' => $selecionados - $comAlvo->count(), 'sem_mudanca' => 0, 'sem_unidade' => 0];
        $mudancas = [];

        foreach ($alvo->groupBy('produto_id') as $doProduto) {
            $mudou = false;
            foreach ($doProduto as $linha) {
                $antes = (float) $linha->price;
                $riscadoAntes = $linha->prev_price === null ? null : (float) $linha->prev_price;
                if ($preco === $antes && $precoAntigo === $riscadoAntes) {
                    continue;
                }
                $mudou = true;
                $mudancas[] = [
                    'quantidade_produto_id' => $linha->id,
                    'produto_id' => $linha->produto_id,
                    'embalagem' => Str::ucfirst($linha->label),
                    'price_antes' => $antes,
                    'prev_price_antes' => $riscadoAntes,
                    'price_depois' => $preco,
                    'prev_price_depois' => $precoAntigo,
                ];
            }
            if (! $mudou) {
                $fora['sem_mudanca']++;
            }
        }

        // Só há o que copiar (tipo e quantidade) se alguém da seleção já tem a embalagem, e acima de 1.
        [$quantidade, $unidade] = explode('-', $embalagem) + [1 => 'un'];
        $novos = collect();
        if ((int) $quantidade > 1 && $alvo->isNotEmpty()) {
            $novos = $linhas->groupBy('produto_id')->reject(fn ($p, $id) => $comAlvo->contains($id))
                ->filter(fn (Collection $p) => $p->contains(fn ($l) => self::chave($l) === "1-$unidade"));
        }
        if ($criar) {
            // O tipo mais usado entre quem já tem.
            $modelo = $alvo->groupBy('quantidade_tipo_id')->sortByDesc(fn (Collection $g) => $g->count())->first()?->first();
            foreach ($novos as $produtoId => $doProduto) {
                $mudancas[] = [
                    'quantidade_produto_id' => null,
                    'produto_id' => $produtoId,
                    'embalagem' => Str::ucfirst($modelo->label),
                    'quantidade_tipo_id' => $modelo->quantidade_tipo_id,
                    'quantidade' => (int) $modelo->quantidade,
                    'outras' => $doProduto->filter(fn ($l) => (int) $l->quantidade > 1)->map(fn ($l) => Str::ucfirst($l->label))->values()->all(),
                    'price_antes' => null,
                    'prev_price_antes' => null,
                    'price_depois' => $preco,
                    'prev_price_depois' => $precoAntigo,
                ];
            }
            $fora['sem_unidade'] = $fora['sem_embalagem'] - $novos->count();
            $fora['sem_embalagem'] = 0;
        }

        return [
            'alterar' => count(array_unique(array_column($mudancas, 'produto_id'))),
            'podem_criar' => $novos->count(),
            'fora' => $fora,
            'mudancas' => $mudancas,
        ];
    }
}
