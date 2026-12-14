<?php

use App\Enums\PublicoBrinde;
use Carbon\Carbon;

// Recomendação com validade, público e segmento (#121).

function regraXY(array $extra = []): array
{
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id] + $extra);

    return [$x, $y];
}

// Device novo a cada chamada: a supressão por janela (ADR 0012) não mascara o filtro.
function servidas($test, $x): array
{
    return $test->postJson('/api/carrinhos/recomendacoes', ['produtos' => [['id' => $x->id]], 'device_id' => uniqid('dev-121-')])
        ->assertOk()->json('recomendacoes');
}

it('PublicoBrinde::para devolve os públicos de cada identidade', function () {
    expect(PublicoBrinde::para(null))->toBe(['convidado', 'ambos'])
        ->and(PublicoBrinde::para(createCliente()))->toBe(['logado', 'ambos']);
});

it('a validade vale até o fim do dia em Brasília, e não mais', function () {
    $this->travelTo(Carbon::parse('2026-12-20 23:30', 'America/Sao_Paulo')); // já 21/12 em UTC
    [$x] = regraXY(['validade' => '2026-12-20']);
    expect(servidas($this, $x))->toHaveCount(1);

    $this->travelTo(Carbon::parse('2026-12-21 00:10', 'America/Sao_Paulo'));
    expect(servidas($this, $x))->toHaveCount(0);
});

it('convidado só vê regra de convidado ou ambos; logado só de logado ou ambos', function () {
    [$x] = regraXY(['publico' => 'logado']);
    expect(servidas($this, $x))->toHaveCount(0);

    actingAsCliente();
    expect(servidas($this, $x))->toHaveCount(1);
});

it('regra de convidado não aparece para logado', function () {
    [$x] = regraXY(['publico' => 'convidado']);
    expect(servidas($this, $x))->toHaveCount(1);

    actingAsCliente();
    expect(servidas($this, $x))->toHaveCount(0);
});

it('com segmento: membro vê, não membro não, e segmento desligado ninguém', function () {
    $segmento = createSegmento();
    [$x] = regraXY(['publico' => 'logado', 'segmento_id' => $segmento->id]);

    actingAsCliente();
    expect(servidas($this, $x))->toHaveCount(0);

    $membro = actingAsCliente();
    $segmento->clientes()->attach($membro->id);
    expect(servidas($this, $x))->toHaveCount(1);

    $segmento->update(['ativo' => false]);
    expect(servidas($this, $x))->toHaveCount(0);
});

it('segmento só é aceito com público logado: 422 fora disso', function () {
    actingAsAdmin();
    $segmento = createSegmento();
    $base = [
        'gatilho_tipo' => 'global',
        'produto_recomendado_id' => createCatalogProduto('Y')->id,
        'segmento_id' => $segmento->id,
    ];

    $this->postJson('/api/recomendacoes', $base + ['publico' => 'ambos'])
        ->assertStatus(422)->assertJsonValidationErrors(['segmento_id']);
    $this->postJson('/api/recomendacoes', $base + ['publico' => 'convidado'])
        ->assertStatus(422)->assertJsonValidationErrors(['segmento_id']);
    $this->postJson('/api/recomendacoes', $base + ['publico' => 'logado', 'validade' => '2000-01-01'])
        ->assertStatus(422)->assertJsonValidationErrors(['validade']);

    $this->postJson('/api/recomendacoes', $base + ['publico' => 'logado'])->assertOk();
    $this->assertDatabaseHas('recomendacoes', ['segmento_id' => $segmento->id, 'publico' => 'logado']);
});

it('segmento com recomendação vinculada não pode ser excluído: 409', function () {
    actingAsAdmin();
    $segmento = createSegmento();
    createRecomendacao(['gatilho_tipo' => 'global', 'publico' => 'logado', 'segmento_id' => $segmento->id]);

    $this->deleteJson("/api/segmentos/{$segmento->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Segmento com recomendações vinculadas não pode ser excluído. Tire o segmento das recomendações primeiro.');
});

it('PUT que troca o público para não-logado sem mandar segmento_id limpa o segmento', function () {
    actingAsAdmin();
    $segmento = createSegmento();
    $regra = createRecomendacao(['gatilho_tipo' => 'global', 'publico' => 'logado', 'segmento_id' => $segmento->id]);

    $this->putJson("/api/recomendacoes/{$regra->id}", [
        'gatilho_tipo' => 'global',
        'produto_recomendado_id' => $regra->produto_recomendado_id,
        'publico' => 'ambos',
    ])->assertOk();

    expect($regra->fresh()->segmento_id)->toBeNull();
});
