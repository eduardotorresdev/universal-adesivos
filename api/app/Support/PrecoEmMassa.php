<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Regra do preço em massa do CMS (#166), sem banco: agrupa as embalagens, calcula o preço novo e o
 * riscado, e monta o plano (o que muda e quem fica de fora, e por quê). A prévia e a alteração usam o
 * mesmo plano, então a contagem da prévia é a que o POST confere (`esperado`).
 */
final class PrecoEmMassa
{
    public const TODAS = 'todas';

    public const MAXIMO = 999999.99; // double(8,2) de quantidade_produtos

    /** Embalagem equivalente: tipo de quantidade + quantidade. */
    public static function chave(object $linha): string
    {
        return $linha->quantidade_tipo_id.'-'.$linha->quantidade;
    }

    /** Grupos de embalagem da seleção, com quantos produtos têm cada um (os maiores primeiro). */
    public static function grupos(Collection $linhas): array
    {
        return $linhas->groupBy(fn ($l) => self::chave($l))
            ->map(fn (Collection $g, string $chave) => [
                'chave' => $chave,
                'label' => Str::ucfirst($g->first()->label),
                'produtos' => $g->pluck('produto_id')->unique()->count(),
            ])
            ->sortByDesc('produtos')
            ->values()
            ->all();
    }

    public static function novoPreco(float $atual, string $modo, float $valor): float
    {
        return round(match ($modo) {
            'definir' => $valor,
            'percentual' => $atual * (1 + $valor / 100),
            'valor' => $atual + $valor,
        }, 2);
    }

    /**
     * Riscado marcado: grava o preço atual, só onde o preço cai. Nos outros casos o riscado que ficaria
     * ≤ ao preço novo é apagado: nunca "de R$ 20 por R$ 25".
     */
    public static function novoRiscado(float $atual, ?float $riscado, float $novo, bool $marcado): ?float
    {
        if ($marcado && $novo < $atual) {
            return $atual;
        }

        return $riscado !== null && $riscado <= $novo ? null : $riscado;
    }

    /**
     * @param  int  $selecionados  produtos da seleção
     * @param  Collection  $linhas  embalagens (quantidade_produtos) dos produtos selecionados, com `label`
     * @return array{alterar: int, fora: array<string, int>, mudancas: list<array>}
     */
    public static function plano(int $selecionados, Collection $linhas, string $embalagem, string $modo, float $valor, bool $riscado): array
    {
        $alvo = $embalagem === self::TODAS ? $linhas : $linhas->filter(fn ($l) => self::chave($l) === $embalagem);
        $fora = ['sem_embalagem' => $selecionados - $alvo->pluck('produto_id')->unique()->count(), 'nao_positivo' => 0, 'acima_do_maximo' => 0, 'sem_mudanca' => 0];
        $mudancas = [];
        $alterar = 0;

        foreach ($alvo->groupBy('produto_id') as $doProduto) {
            $motivos = [];
            $mudou = false;
            foreach ($doProduto as $linha) {
                $antes = (float) $linha->price;
                $riscadoAntes = $linha->prev_price === null ? null : (float) $linha->prev_price;
                $depois = self::novoPreco($antes, $modo, $valor);
                if ($depois <= 0) {
                    $motivos[] = 'nao_positivo';

                    continue;
                }
                if ($depois > self::MAXIMO) {
                    $motivos[] = 'acima_do_maximo';

                    continue;
                }
                $riscadoDepois = self::novoRiscado($antes, $riscadoAntes, $depois, $riscado);
                if ($depois === $antes && $riscadoDepois === $riscadoAntes) {
                    $motivos[] = 'sem_mudanca';

                    continue;
                }
                $mudou = true;
                $mudancas[] = [
                    'quantidade_produto_id' => $linha->id,
                    'produto_id' => $linha->produto_id,
                    'embalagem' => Str::ucfirst($linha->label),
                    'price_antes' => $antes,
                    'prev_price_antes' => $riscadoAntes,
                    'price_depois' => $depois,
                    'prev_price_depois' => $riscadoDepois,
                ];
            }
            if ($mudou) {
                $alterar++;
            } else {
                $fora[$motivos[0]]++;
            }
        }

        return ['alterar' => $alterar, 'fora' => $fora, 'mudancas' => $mudancas];
    }

    /** Os de maior variação (em R$) primeiro. */
    public static function exemplos(array $mudancas, int $quantos = 5): array
    {
        usort($mudancas, fn ($a, $b) => abs($b['price_depois'] - $b['price_antes']) <=> abs($a['price_depois'] - $a['price_antes']));

        return array_slice($mudancas, 0, $quantos);
    }
}
