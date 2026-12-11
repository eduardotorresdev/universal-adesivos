<?php

use App\Services\Recomendacao\MetricasRecomendacaoService;

beforeEach(function () {
    $this->service = new MetricasRecomendacaoService();
});

it('funil conta os quatro estagios', function () {
    $funil = $this->service->montarFunil(['disparo' => 10, 'servida' => 6, 'vista' => 4, 'conversao' => 1]);

    expect($funil['disparo'])->toBe(10)
        ->and($funil['servida'])->toBe(6)
        ->and($funil['vista'])->toBe(4)
        ->and($funil['conversao'])->toBe(1);
});

it('taxas sao entre estagios consecutivos', function () {
    $funil = $this->service->montarFunil(['disparo' => 10, 'servida' => 6, 'vista' => 4, 'conversao' => 1]);

    expect($funil['taxas']['servida_disparo'])->toBe(0.6)
        ->and($funil['taxas']['vista_servida'])->toEqualWithDelta(0.667, 0.001)
        ->and($funil['taxas']['conversao_vista'])->toBe(0.25)
        ->and($funil['headline'])->toBe(0.25);
});

it('taxa com denominador zero eh null', function () {
    $funil = $this->service->montarFunil(['disparo' => 0, 'servida' => 0, 'vista' => 0, 'conversao' => 0]);

    expect($funil['taxas']['servida_disparo'])->toBeNull()
        ->and($funil['taxas']['vista_servida'])->toBeNull()
        ->and($funil['taxas']['conversao_vista'])->toBeNull()
        ->and($funil['headline'])->toBeNull();
});

it('disparo maior que servida produz taxa menor ou igual a 1', function () {
    $funil = $this->service->montarFunil(['disparo' => 10, 'servida' => 10]);
    expect($funil['taxas']['servida_disparo'])->toBe(1.0);

    $funil = $this->service->montarFunil(['disparo' => 10, 'servida' => 3]);
    expect($funil['taxas']['servida_disparo'])->toBe(0.3);
});

it('agrega por regra separadamente', function () {
    $linhas = [
        ['recomendacao_id' => 1, 'tipo' => 'disparo', 'total' => 10],
        ['recomendacao_id' => 1, 'tipo' => 'servida', 'total' => 5],
        ['recomendacao_id' => 2, 'tipo' => 'disparo', 'total' => 4],
        ['recomendacao_id' => 2, 'tipo' => 'servida', 'total' => 4],
    ];

    $porRegra = collect($this->service->porRegra($linhas))->keyBy('id');

    expect($porRegra[1]['disparo'])->toBe(10)
        ->and($porRegra[1]['servida'])->toBe(5)
        ->and($porRegra[2]['disparo'])->toBe(4)
        ->and($porRegra[2]['servida'])->toBe(4);
});

it('agrega por produto separadamente', function () {
    $linhas = [
        ['produto_recomendado_id' => 100, 'tipo' => 'vista', 'total' => 7],
        ['produto_recomendado_id' => 200, 'tipo' => 'vista', 'total' => 2],
        ['produto_recomendado_id' => 200, 'tipo' => 'conversao', 'total' => 1],
    ];

    $porProduto = collect($this->service->porProduto($linhas))->keyBy('id');

    expect($porProduto[100]['vista'])->toBe(7)
        ->and($porProduto[100]['conversao'])->toBe(0)
        ->and($porProduto[200]['vista'])->toBe(2)
        ->and($porProduto[200]['conversao'])->toBe(1);
});

it('porChave agrupa por campo arbitrario (brinde_id) e serve o brinde', function () {
    $linhas = [
        ['brinde_id' => 1, 'produto_brinde_id' => 10, 'tipo' => 'disparo', 'total' => 5],
        ['brinde_id' => 1, 'produto_brinde_id' => 10, 'tipo' => 'servida', 'total' => 2],
        ['brinde_id' => 1, 'produto_brinde_id' => 10, 'tipo' => 'conversao', 'total' => 1],
        ['brinde_id' => 2, 'produto_brinde_id' => 20, 'tipo' => 'disparo', 'total' => 3],
        ['brinde_id' => null, 'produto_brinde_id' => null, 'tipo' => 'disparo', 'total' => 9],
    ];

    $porRegra = collect($this->service->porChave($linhas, 'brinde_id'))->keyBy('id');
    $porProduto = collect($this->service->porChave($linhas, 'produto_brinde_id'))->keyBy('id');

    // chave nula é ignorada (não vira grupo)
    expect($porRegra)->toHaveCount(2)
        ->and($porRegra[1]['disparo'])->toBe(5)
        ->and($porRegra[1]['servida'])->toBe(2)
        ->and($porRegra[1]['conversao'])->toBe(1)
        ->and($porRegra[2]['disparo'])->toBe(3)
        ->and($porProduto[10]['servida'])->toBe(2)
        ->and($porProduto[20]['disparo'])->toBe(3);
});

it('serie mescla duas fontes no mesmo dia sem perder tipo', function () {
    // eventos dão disparo/servida/vista; resgates dão conversao — concatenados p/ o brinde (#95)
    $linhas = [
        ['dia' => '2026-07-01', 'tipo' => 'disparo', 'total' => 3],
        ['dia' => '2026-07-01', 'tipo' => 'conversao', 'total' => 1],
        ['dia' => '2026-07-02', 'tipo' => 'servida', 'total' => 2],
    ];

    $serie = $this->service->montarSerie($linhas);

    expect($serie[0])->toBe(['dia' => '2026-07-01', 'disparo' => 3, 'servida' => 0, 'vista' => 0, 'conversao' => 1])
        ->and($serie[1])->toBe(['dia' => '2026-07-02', 'disparo' => 0, 'servida' => 2, 'vista' => 0, 'conversao' => 0]);
});

it('monta serie diaria agrupando por dia', function () {
    $linhas = [
        ['dia' => '2026-07-01', 'tipo' => 'disparo', 'total' => 3],
        ['dia' => '2026-07-01', 'tipo' => 'servida', 'total' => 2],
        ['dia' => '2026-07-02', 'tipo' => 'disparo', 'total' => 1],
    ];

    $serie = $this->service->montarSerie($linhas);

    expect($serie)->toHaveCount(2)
        ->and($serie[0])->toBe(['dia' => '2026-07-01', 'disparo' => 3, 'servida' => 2, 'vista' => 0, 'conversao' => 0])
        ->and($serie[1])->toBe(['dia' => '2026-07-02', 'disparo' => 1, 'servida' => 0, 'vista' => 0, 'conversao' => 0]);
});
