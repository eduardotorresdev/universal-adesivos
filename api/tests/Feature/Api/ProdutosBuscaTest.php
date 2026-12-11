<?php

it('busca exige admin', function () {
    actingAsCliente();

    $this->getJson('/api/produtos/busca?q=ade')->assertForbidden();
});

it('busca produto min 3 chars', function () {
    actingAsAdmin();

    $this->getJson('/api/produtos/busca?q=ab')->assertStatus(422);
    $this->getJson('/api/produtos/busca?q=ade')->assertOk();
});

it('busca produto tokenizada por titulo e codigo', function () {
    actingAsAdmin();

    ['produto' => $honda] = makeCatalogProduct(['title' => 'Adesivo Honda']);
    $honda->forceFill(['id' => 553])->save();
    ['produto' => $yamaha] = makeCatalogProduct(['title' => 'Adesivo Yamaha']);

    $this->getJson('/api/produtos/busca?q=honda+ade')
        ->assertOk()
        ->assertJsonPath('data.0.id', 553)
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/produtos/busca?q=553')
        ->assertOk()
        ->assertJsonPath('data.0.id', 553);
});

it('busca produto nao retorna soft deleted', function () {
    actingAsAdmin();

    ['produto' => $produto] = makeCatalogProduct(['title' => 'Adesivo Sumido']);
    $produto->delete();

    $this->getJson('/api/produtos/busca?q=sumido')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('busca produto payload e minimo com id e title', function () {
    actingAsAdmin();

    makeCatalogProduct(['title' => 'Adesivo Minimo']);

    $response = $this->getJson('/api/produtos/busca?q=minimo')->assertOk();

    expect($response->json('data.0'))->toHaveKeys(['id', 'title'])
        ->and($response->json('data.0'))->not->toHaveKey('description');
});

it('busca produto pagina via parametro pagina', function () {
    actingAsAdmin();

    foreach (range(1, 12) as $n) {
        makeCatalogProduct(['title' => "Adesivo Pagina $n"]);
    }

    $primeira = $this->getJson('/api/produtos/busca?q=pagina')->assertOk();
    expect($primeira->json('data'))->toHaveCount(10);
    expect($primeira->json('pagination.ultima_pagina'))->toBe(2);

    $segunda = $this->getJson('/api/produtos/busca?q=pagina&pagina=2')->assertOk();
    expect($segunda->json('data'))->toHaveCount(2);
});
