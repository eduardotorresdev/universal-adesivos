<?php

use App\Support\PrecoUnitario;

$emb = fn (float $price, int $quantidade) => (object) ['price' => $price, 'quantidade' => $quantidade];

it('pacote de 50 a R$ 700 contra a unidade a R$ 16: R$ 14 cada, -12%', function () use ($emb) {
    expect(PrecoUnitario::de([$emb(16, 1), $emb(700, 50)], 1))
        ->toBe(['unitario' => 14.0, 'quantidade' => 50, 'economia' => ['pct' => 12, 'por_unidade' => 2.0]])
        ->and(PrecoUnitario::de([$emb(16, 1), $emb(700, 50)], 0))->toBeNull();
});

it('pacote mais caro por unidade: unitário sem selo, e não é pré-selecionado', function () use ($emb) {
    expect(PrecoUnitario::de([$emb(16, 1), $emb(900, 50)], 1)['economia'])->toBeNull()
        ->and(PrecoUnitario::padrao([$emb(16, 1), $emb(900, 50)]))->toBe(0);
});

it('pré-seleciona o menor unitário; empate fica com a menor quantidade', function () use ($emb) {
    expect(PrecoUnitario::padrao([$emb(16, 1), $emb(75, 5), $emb(700, 50)]))->toBe(2)
        ->and(PrecoUnitario::padrao([$emb(16, 1), $emb(1400, 100), $emb(700, 50)]))->toBe(2)
        ->and(PrecoUnitario::padrao([]))->toBe(0);
});
