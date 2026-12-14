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
     * @return array{unitario: float, quantidade: int, unidade: string, economia: ?array{pct: int, por_unidade: float}}|null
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
        $unidade = self::unidadeDe($pk);

        // Referência: a de menor quantidade **da mesma unidade** (par não se compara com unidade).
        $ref = $lista->filter(fn ($p) => self::unidadeDe($p) === $unidade && (int) $p->quantidade >= 1)->sortBy(fn ($p) => (int) $p->quantidade)->first();
        $economia = null;
        if ($ref && $ref !== $pk && (int) $ref->quantidade < $qtd) {
            $refUnitario = round((float) $ref->price / (int) $ref->quantidade, 2);
            $porUnidade = round($refUnitario - $unitario, 2);
            $pct = (int) floor($porUnidade / $refUnitario * 100);
            if ($porUnidade > 0 && $pct >= 1) {
                $economia = ['pct' => $pct, 'por_unidade' => $porUnidade];
            }
        }

        return ['unitario' => $unitario, 'quantidade' => $qtd, 'unidade' => $unidade, 'economia' => $economia];
    }

    /** `par` nos tipos "… com {n} pares" (atributo `unidade` do QuantidadeProduto); senão `un`. */
    private static function unidadeDe($p): string
    {
        return ($p->unidade ?? 'un') === 'par' ? 'par' : 'un';
    }

    /** Índice pré-selecionado: menor unitário entre as que economizam (empate: menor quantidade); senão 0. */
    public static function padrao(iterable $embalagens): int
    {
        $lista = collect($embalagens)->values();
        // Só compara com a unidade da 1ª embalagem: preço de 1 par e de 1 unidade não se comparam.
        $unidadeBase = $lista->isNotEmpty() ? self::unidadeDe($lista->first()) : 'un';
        $melhor = 0;
        $melhorUn = null;
        foreach ($lista->keys() as $i) {
            $un = self::de($lista, $i);
            if (! $un || ! $un['economia'] || $un['unidade'] !== $unidadeBase) {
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
