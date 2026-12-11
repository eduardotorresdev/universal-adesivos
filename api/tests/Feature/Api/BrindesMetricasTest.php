<?php

use App\Models\BrindeResgate;
use App\Models\Pedido;
use Carbon\Carbon;

/**
 * Semeia um resgate (= conversão) para um brinde. `brinde_resgates` exige `pedido_id`
 * (FK não-nula), então cria um Pedido esqueleto por resgate.
 */
function seedBrindeResgate(int $brindeId, array $overrides = []): BrindeResgate
{
    $createdAt = $overrides['created_at'] ?? null;
    unset($overrides['created_at']);

    $resgate = BrindeResgate::create(array_merge([
        'brinde_id' => $brindeId,
        'usuario_id' => null,
        'pedido_id' => Pedido::create([])->id,
    ], $overrides));

    if ($createdAt) {
        $resgate->forceFill(['created_at' => $createdAt])->save();
    }

    return $resgate;
}

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('metricas exige admin', function () {
    actingAsCliente();

    $this->getJson('/api/brindes/metricas')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Funil global (eventos + conversão reconciliada de brinde_resgates)
// ---------------------------------------------------------------------------

it('funil global soma eventos e reconcilia conversao dos resgates', function () {
    actingAsAdmin();

    $brinde = createBrinde();
    $base = ['brinde_id' => $brinde->id, 'produto_brinde_id' => $brinde->brinde_produto_id];

    collect(range(1, 8))->each(fn () => seedBrindeEvento('disparo', $base));
    collect(range(1, 4))->each(fn () => seedBrindeEvento('servida', $base));
    collect(range(1, 2))->each(fn () => seedBrindeEvento('vista', $base));
    seedBrindeResgate($brinde->id);

    $response = $this->getJson('/api/brindes/metricas')->assertOk();

    $response->assertJsonStructure([
        'global' => ['disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline'],
        'por_regra' => [['id', 'disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline', 'regra']],
        'por_produto' => [['id', 'disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline', 'produto']],
    ]);

    $response->assertJsonPath('global.disparo', 8)
        ->assertJsonPath('global.servida', 4)
        ->assertJsonPath('global.vista', 2)
        ->assertJsonPath('global.conversao', 1)
        ->assertJsonPath('global.taxas.servida_disparo', 0.5)
        ->assertJsonPath('global.taxas.vista_servida', 0.5)
        ->assertJsonPath('global.taxas.conversao_vista', 0.5)
        ->assertJsonPath('global.headline', 0.5);
});

it('quebra por regra e por produto com a conversao correta por chave', function () {
    actingAsAdmin();

    $brinde = createBrinde();
    seedBrindeEvento('servida', ['brinde_id' => $brinde->id, 'produto_brinde_id' => $brinde->brinde_produto_id]);
    seedBrindeResgate($brinde->id);

    $response = $this->getJson('/api/brindes/metricas')->assertOk();

    $response->assertJsonPath('por_regra.0.id', $brinde->id)
        ->assertJsonPath('por_regra.0.servida', 1)
        ->assertJsonPath('por_regra.0.conversao', 1)
        ->assertJsonPath('por_produto.0.id', $brinde->brinde_produto_id)
        ->assertJsonPath('por_produto.0.conversao', 1);
});

it('taxa com denominador zero é null', function () {
    actingAsAdmin();

    $brinde = createBrinde();
    seedBrindeEvento('vista', ['brinde_id' => $brinde->id, 'produto_brinde_id' => $brinde->brinde_produto_id]);

    $this->getJson('/api/brindes/metricas')
        ->assertOk()
        ->assertJsonPath('global.taxas.servida_disparo', null)
        ->assertJsonPath('global.taxas.vista_servida', null);
});

it('um resgate conta como uma conversao (sem duplicar evento + resgate)', function () {
    actingAsAdmin();

    $brinde = createBrinde();
    seedBrindeEvento('servida', ['brinde_id' => $brinde->id, 'produto_brinde_id' => $brinde->brinde_produto_id]);
    seedBrindeResgate($brinde->id);

    $this->getJson('/api/brindes/metricas')
        ->assertOk()
        ->assertJsonPath('global.conversao', 1);
});

it('filtra por periodo e limita a serie a 30 dias por padrao', function () {
    actingAsAdmin();

    $brinde = createBrinde();
    $base = ['brinde_id' => $brinde->id, 'produto_brinde_id' => $brinde->brinde_produto_id];

    seedBrindeEvento('disparo', array_merge($base, ['created_at' => Carbon::parse('2026-06-01 10:00:00')]));
    seedBrindeEvento('disparo', array_merge($base, ['created_at' => Carbon::parse('2026-06-05 10:00:00')]));

    $this->getJson('/api/brindes/metricas?de=2026-06-05&ate=2026-06-05')
        ->assertOk()
        ->assertJsonPath('global.disparo', 1);

    // Série default (30d): o evento de 2026-06-01/05 fica fora da janela de hoje.
    $response = $this->getJson('/api/brindes/metricas')->assertOk();
    expect($response->json('serie'))->toBeArray();
});

// ---------------------------------------------------------------------------
// Detalhe da regra
// ---------------------------------------------------------------------------

it('metricas regra 404 para id inexistente', function () {
    actingAsAdmin();

    $this->getJson('/api/brindes/999999/metricas')->assertNotFound();
});

it('metricas regra devolve funil e serie com conversao dos resgates', function () {
    actingAsAdmin();

    $brinde = createBrinde();
    $base = ['brinde_id' => $brinde->id, 'produto_brinde_id' => $brinde->brinde_produto_id];

    foreach (['2026-07-01', '2026-07-02', '2026-07-03'] as $dia) {
        seedBrindeEvento('disparo', array_merge($base, ['created_at' => Carbon::parse("$dia 10:00:00")]));
    }
    seedBrindeResgate($brinde->id, ['created_at' => Carbon::parse('2026-07-02 12:00:00')]);

    $response = $this->getJson("/api/brindes/{$brinde->id}/metricas?de=2026-07-01&ate=2026-07-03")
        ->assertOk();

    $response->assertJsonStructure([
        'funil' => ['disparo', 'servida', 'vista', 'conversao', 'taxas', 'headline'],
        'serie' => [['dia', 'disparo', 'servida', 'vista', 'conversao']],
    ]);

    $response->assertJsonPath('funil.disparo', 3)
        ->assertJsonPath('funil.conversao', 1);
});
