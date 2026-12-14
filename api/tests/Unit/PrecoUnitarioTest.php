<?php

use App\Support\PrecoUnitario;

$emb = fn (float $price, int $quantidade) => (object) ['price' => $price, 'quantidade' => $quantidade];

it('pacote de 50 a R$ 700 contra a unidade a R$ 16: R$ 14 cada, -12%', function () use ($emb) {
    expect(PrecoUnitario::de([$emb(16, 1), $emb(700, 50)], 1))
        ->toBe(['unitario' => 14.0, 'quantidade' => 50, 'unidade' => 'un', 'economia' => ['pct' => 12, 'por_unidade' => 2.0]])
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

it('par e unidade não se comparam: sem selo nem pré-seleção; entre pares, "por par"', function () {
    $par = fn (float $price, int $q) => (object) ['price' => $price, 'quantidade' => $q, 'unidade' => 'par'];
    $un = fn (float $price, int $q) => (object) ['price' => $price, 'quantidade' => $q, 'unidade' => 'un'];

    expect(PrecoUnitario::de([$par(20, 1), $un(100, 10)], 1)['economia'])->toBeNull()
        ->and(PrecoUnitario::padrao([$par(20, 1), $un(100, 10)]))->toBe(0)
        ->and(PrecoUnitario::de([$par(7, 1), $par(50, 10)], 1))
        ->toBe(['unitario' => 5.0, 'quantidade' => 10, 'unidade' => 'par', 'economia' => ['pct' => 28, 'por_unidade' => 2.0]]);
});

it('o tipo "com pares" vira unidade par no JSON da embalagem', function () {
    expect(\App\Models\QuantidadeProduto::unidadeDoTemplate('embalagem com 1 par'))->toBe('par')
        ->and(\App\Models\QuantidadeProduto::unidadeDoTemplate('cartela com {n} pares'))->toBe('par')
        ->and(\App\Models\QuantidadeProduto::unidadeDoTemplate('embalagem com 1 unidade'))->toBe('un')
        ->and(\App\Models\QuantidadeProduto::unidadeDoTemplate('parafuso'))->toBe('un');
});
