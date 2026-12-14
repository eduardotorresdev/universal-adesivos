<?php

// Brinde restrito a um segmento (#122), como a recomendação (#121).

function carrinhoComMeta(): void
{
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
}

function payloadBrinde(array $extra = []): array
{
    return [
        'nome' => 'Brinde do segmento',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => makeCatalogProduct(['title' => 'Chaveiro'])['produto']->id,
    ] + $extra;
}

it('com segmento: membro ganha, não membro não, e segmento desligado ninguém', function () {
    $segmento = createSegmento();
    $brinde = createBrinde(['publico' => 'logado', 'segmento_id' => $segmento->id]);

    actingAsCliente();
    carrinhoComMeta();
    expect($this->getJson('/api/carrinhos')->assertOk()->json('brinde'))->toBeNull();

    $membro = actingAsCliente();
    $segmento->clientes()->attach($membro->id);
    carrinhoComMeta();
    expect($this->getJson('/api/carrinhos')->json('brinde.brinde_id'))->toBe($brinde->id);

    $segmento->update(['ativo' => false]);
    expect($this->getJson('/api/carrinhos')->json('brinde'))->toBeNull();
});

it('brinde sem segmento segue valendo para todo logado', function () {
    $brinde = createBrinde(['publico' => 'logado']);
    actingAsCliente();
    carrinhoComMeta();

    expect($this->getJson('/api/carrinhos')->json('brinde.brinde_id'))->toBe($brinde->id);
});

it('segmento só é aceito com público logado: 422 fora disso', function () {
    actingAsAdmin();
    $segmento = createSegmento();

    $this->postJson('/api/brindes', payloadBrinde(['publico' => 'ambos', 'segmento_id' => $segmento->id]))
        ->assertStatus(422)->assertJsonValidationErrors(['segmento_id']);
    $this->postJson('/api/brindes', payloadBrinde(['publico' => 'convidado', 'segmento_id' => $segmento->id]))
        ->assertStatus(422)->assertJsonValidationErrors(['segmento_id']);

    $this->postJson('/api/brindes', payloadBrinde(['publico' => 'logado', 'segmento_id' => $segmento->id]))->assertOk();
    $this->assertDatabaseHas('brindes', ['segmento_id' => $segmento->id, 'publico' => 'logado']);
});

it('segmento com brinde vinculado não pode ser excluído: 409', function () {
    actingAsAdmin();
    $segmento = createSegmento();
    createBrinde(['publico' => 'logado', 'segmento_id' => $segmento->id]);

    $this->deleteJson("/api/segmentos/{$segmento->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Segmento com brindes vinculados não pode ser excluído. Tire o segmento dos brindes primeiro.');
});

it('PUT que troca o público para não-logado sem mandar segmento_id limpa o segmento', function () {
    actingAsAdmin();
    $segmento = createSegmento();
    $brinde = createBrinde(['publico' => 'logado', 'segmento_id' => $segmento->id]);

    $this->putJson("/api/brindes/{$brinde->id}", payloadBrinde(['publico' => 'ambos', 'brinde_produto_id' => $brinde->brinde_produto_id]))->assertOk();

    expect($brinde->fresh()->segmento_id)->toBeNull();
});
