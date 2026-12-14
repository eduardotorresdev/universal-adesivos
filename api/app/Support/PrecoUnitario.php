<?php

namespace App\Support;

/**
 * Preço por unidade e "leve mais, pague menos" das embalagens (#156), para a vitrine em Blade.
 * Mesma regra de `resources/ts/precoUnitario.ts` e `app/lib/precoUnitario.ts`: mudou uma, mude as três.
 */
class PrecoUnitario
{
    /**
     * @param  iterable  $embalagens  cada uma com `price` (total do pacote) e `quantidade`
     * @return array{unitario: float, quantidade: int, economia: ?array{pct: int, por_unidade: float}}|null
     */
    public static function de(iterable $embalagens, int $i): ?array
    {
        $lista = collect($embalagens)->values();
        $pk = $lista->get($i);
        $qtd = (int) ($pk->quantidade ?? 0);
        if (! $pk || $qtd <= 1) {
            return null;
        }
        $unitario = round((float) $pk->price / $qtd, 2);

        // Referência: a de menor quantidade (normalmente a "1 unidade").
        $ref = $lista->filter(fn ($p) => (int) $p->quantidade >= 1)->sortBy(fn ($p) => (int) $p->quantidade)->first();
        $economia = null;
        if ($ref && $ref !== $pk && (int) $ref->quantidade < $qtd) {
            $refUnitario = round((float) $ref->price / (int) $ref->quantidade, 2);
            $porUnidade = round($refUnitario - $unitario, 2);
            $pct = (int) floor($porUnidade / $refUnitario * 100);
            if ($porUnidade > 0 && $pct >= 1) {
                $economia = ['pct' => $pct, 'por_unidade' => $porUnidade];
            }
        }

        return ['unitario' => $unitario, 'quantidade' => $qtd, 'economia' => $economia];
    }

    /** Índice pré-selecionado: menor unitário entre as que economizam (empate: menor quantidade); senão 0. */
    public static function padrao(iterable $embalagens): int
    {
        $lista = collect($embalagens)->values();
        $melhor = 0;
        $melhorUn = null;
        foreach ($lista->keys() as $i) {
            $un = self::de($lista, $i);
            if (! $un || ! $un['economia']) {
                continue;
            }
            if (! $melhorUn || $un['unitario'] < $melhorUn['unitario']
                || ($un['unitario'] == $melhorUn['unitario'] && $un['quantidade'] < $melhorUn['quantidade'])) {
                $melhor = $i;
                $melhorUn = $un;
            }
        }

        return $melhor;
    }
}
