<?php

use Carbon\Carbon;

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('metricas exige admin', function () {
    actingAsCliente();

    $this->getJson('/api/recomendacoes/metricas')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Dashboard (global / por regra / por produto)
// ---------------------------------------------------------------------------

it('metricas retorna global por regra e por produto', function () {
    actingAsAdmin();

    $regra = createRecomendacao();
    seedRecomendacaoEvento('disparo', ['recomendacao_id' => $regra->id, 'produto_recomendado_id' => $regra->produto_recomendado_id]);
    seedRecomendacaoEvento('servida', ['recomendacao_id' => $regra->id, 'produto_recomendado_id' => $regra->produto_recomendado_id]);

    $response = $this->getJson('/api/recomendacoes/metricas')->assertOk();

    $response->assertJsonStructure([
        'global' => ['disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline'],
        'por_regra' => [['id', 'disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline', 'regra']],
        'por_produto' => [['id', 'disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline', 'produto']],
    ]);

    $response->assertJsonPath('global.disparo', 1)
        ->assertJsonPath('global.servida', 1)
        ->assertJsonPath('por_regra.0.id', $regra->id)
        ->assertJsonPath('por_produto.0.id', $regra->produto_recomendado_id);
});

it('metricas dashboard inclui serie global diaria', function () {
    actingAsAdmin();

    $regra = createRecomendacao();
    seedRecomendacaoEvento('disparo', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'created_at' => Carbon::now()->subDays(2),
    ]);
    seedRecomendacaoEvento('conversao', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'created_at' => Carbon::now()->subDays(2),
    ]);

    $response = $this->getJson('/api/recomendacoes/metricas')->assertOk();

    $response->assertJsonStructure([
        'serie' => [['dia', 'disparo', 'servida', 'vista', 'conversao']],
    ]);
    expect($response->json('serie'))->toHaveCount(1);
    $response->assertJsonPath('serie.0.disparo', 1)
        ->assertJsonPath('serie.0.conversao', 1);
});

it('metricas filtra por periodo', function () {
    actingAsAdmin();

    $regra = createRecomendacao();

    seedRecomendacaoEvento('disparo', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'created_at' => Carbon::parse('2026-06-01 10:00:00'),
    ]);
    seedRecomendacaoEvento('disparo', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'created_at' => Carbon::parse('2026-06-05 10:00:00'),
    ]);

    $this->getJson('/api/recomendacoes/metricas?de=2026-06-05&ate=2026-06-05')
        ->assertOk()
        ->assertJsonPath('global.disparo', 1);
});

// ---------------------------------------------------------------------------
// Detalhe da regra
// ---------------------------------------------------------------------------

it('metricas regra 404 para id inexistente', function () {
    actingAsAdmin();

    $this->getJson('/api/recomendacoes/999999/metricas')->assertNotFound();
});

it('metricas regra inclui serie diaria', function () {
    actingAsAdmin();

    $regra = createRecomendacao();

    foreach (['2026-07-01', '2026-07-02', '2026-07-03'] as $dia) {
        seedRecomendacaoEvento('disparo', [
            'recomendacao_id' => $regra->id,
            'produto_recomendado_id' => $regra->produto_recomendado_id,
            'created_at' => Carbon::parse("$dia 10:00:00"),
        ]);
    }

    $response = $this->getJson("/api/recomendacoes/{$regra->id}/metricas?de=2026-07-01&ate=2026-07-03")
        ->assertOk();

    expect($response->json('serie'))->toHaveCount(3);
    $response->assertJsonPath('funil.disparo', 3);
});

it('metricas regra serie default 30 dias', function () {
    actingAsAdmin();

    $regra = createRecomendacao();

    seedRecomendacaoEvento('disparo', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'created_at' => Carbon::now()->subDays(60),
    ]);
    seedRecomendacaoEvento('disparo', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'created_at' => Carbon::now(),
    ]);

    $response = $this->getJson("/api/recomendacoes/{$regra->id}/metricas")->assertOk();

    // funil (counts) é all-time: inclui o evento de 60 dias atrás
    $response->assertJsonPath('funil.disparo', 2);

    // série é limitada aos últimos 30 dias: só o evento de hoje aparece
    expect($response->json('serie'))->toHaveCount(1);
});
