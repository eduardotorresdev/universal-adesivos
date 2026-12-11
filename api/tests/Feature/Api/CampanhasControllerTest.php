<?php

// Cobre a issue #131: CRUD de campanhas (rascunho) no admin CMS. Sem envio/
// dry-run (isso é #136). Foca em autorização, conteúdo, canais, alvo e agendamento.

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('requires auth on all campanha routes', function () {
    $this->getJson('/api/campanhas/table')->assertUnauthorized();
    $this->getJson('/api/campanhas/1')->assertUnauthorized();
    $this->postJson('/api/campanhas')->assertUnauthorized();
    $this->putJson('/api/campanhas/1')->assertUnauthorized();
    $this->deleteJson('/api/campanhas/1')->assertUnauthorized();
});

it('rejects a cliente (non-admin) token on campanha routes', function () {
    actingAsCliente();

    $this->postJson('/api/campanhas', [
        'titulo' => 'X',
        'corpo' => 'Y',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertForbidden();

    $this->getJson('/api/campanhas/table')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Leitura
// ---------------------------------------------------------------------------

it('lists campanhas for admin', function () {
    actingAsAdmin();

    createCampanha(['titulo' => 'Inverno']);
    createCampanha(['titulo' => 'Verão']);

    $this->getJson('/api/campanhas')
        ->assertOk()
        ->assertJsonCount(2);
});

it('paginates campanhas via table endpoint', function () {
    actingAsAdmin();

    createCampanha();

    $this->getJson('/api/campanhas/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('shows a single campanha with the cupom relation loaded', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'CAMP10']);
    $campanha = createCampanha(['titulo' => 'Com cupom', 'cupom_id' => $cupom->id]);

    $this->getJson("/api/campanhas/{$campanha->id}")
        ->assertOk()
        ->assertJsonPath('id', $campanha->id)
        ->assertJsonPath('titulo', 'Com cupom')
        ->assertJsonPath('cupom.codigo', 'CAMP10');
});

it('returns 404 for unknown campanha id', function () {
    actingAsAdmin();

    $this->getJson('/api/campanhas/99999')->assertNotFound();
});

// ---------------------------------------------------------------------------
// Criação — rascunho
// ---------------------------------------------------------------------------

it('creates a draft campanha with status rascunho', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Promoção de inverno',
        'corpo' => 'Descontos da estação',
        'canais' => ['whatsapp', 'notificacoes'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertOk();

    $this->assertDatabaseHas('campanhas', [
        'titulo' => 'Promoção de inverno',
        'alvo_modo' => 'global',
        'status' => 'rascunho',
    ]);

    $campanha = App\Models\Campanha::first();
    expect($campanha->canais)->toBe(['whatsapp', 'notificacoes']);
});

it('links an optional cupom via FK', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'CAMPFK']);

    $this->postJson('/api/campanhas', [
        'titulo' => 'Com cupom',
        'corpo' => 'Use o cupom',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
        'cupom_id' => $cupom->id,
    ])->assertOk();

    $this->assertDatabaseHas('campanhas', [
        'titulo' => 'Com cupom',
        'cupom_id' => $cupom->id,
    ]);
});

it('rejects a cupom_id that does not exist', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Cupom fantasma',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
        'cupom_id' => 99999,
    ])->assertStatus(422)->assertJsonValidationErrors(['cupom_id']);
});

// ---------------------------------------------------------------------------
// Validação — conteúdo / canais
// ---------------------------------------------------------------------------

it('rejects creating campanha with missing required fields', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['titulo', 'corpo', 'canais', 'alvo_modo', 'agendamento_tipo']);
});

it('rejects a campanha with no canais', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Sem canal',
        'corpo' => 'x',
        'canais' => [],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertStatus(422)->assertJsonValidationErrors(['canais']);
});

it('rejects a canal outside the enum', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Canal inválido',
        'corpo' => 'x',
        'canais' => ['sms'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertStatus(422)->assertJsonValidationErrors(['canais.0']);
});

// ---------------------------------------------------------------------------
// Validação — alvo
// ---------------------------------------------------------------------------

it('rejects alvo_modo=segmento with empty segment ids', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Segmento vazio',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'segmento',
        'alvo_segmentos' => [],
        'agendamento_tipo' => 'pontual',
    ])->assertStatus(422)->assertJsonValidationErrors(['alvo_segmentos']);
});

it('rejects alvo_modo=segmento with segmentos missing entirely', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Segmento ausente',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'segmento',
        'agendamento_tipo' => 'pontual',
    ])->assertStatus(422)->assertJsonValidationErrors(['alvo_segmentos']);
});

it('accepts alvo_modo=segmento with at least one segment id', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Segmento ok',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'segmento',
        'alvo_segmentos' => [1, 2],
        'agendamento_tipo' => 'pontual',
    ])->assertOk();

    $campanha = App\Models\Campanha::first();
    expect($campanha->alvo_segmentos)->toBe([1, 2]);
});

it('accepts alvo_modo=global with empty ids', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Global',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertOk();

    $this->assertDatabaseHas('campanhas', ['titulo' => 'Global', 'alvo_modo' => 'global']);
});

it('accepts alvo_modo=fora_de_segmento with empty ids', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Fora de segmento',
        'corpo' => 'x',
        'canais' => ['notificacoes'],
        'alvo_modo' => 'fora_de_segmento',
        'agendamento_tipo' => 'pontual',
    ])->assertOk();

    $this->assertDatabaseHas('campanhas', ['alvo_modo' => 'fora_de_segmento']);
});

// ---------------------------------------------------------------------------
// Agendamento
// ---------------------------------------------------------------------------

it('persists the scheduled date for a pontual campanha', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'Agendada',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
        'agendado_para' => '2026-08-01 09:00:00',
    ])->assertOk();

    $campanha = App\Models\Campanha::first();
    expect($campanha->agendamento_tipo->value)->toBe('pontual');
    expect($campanha->agendado_para->format('Y-m-d H:i:s'))->toBe('2026-08-01 09:00:00');
});

it('rejects agendamento_tipo outside the enum', function () {
    actingAsAdmin();

    $this->postJson('/api/campanhas', [
        'titulo' => 'x',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'quinzenal',
    ])->assertStatus(422)->assertJsonValidationErrors(['agendamento_tipo']);
});

// ---------------------------------------------------------------------------
// Update / delete
// ---------------------------------------------------------------------------

it('updates a campanha titulo and canais', function () {
    actingAsAdmin();

    $campanha = createCampanha(['titulo' => 'Antiga']);

    $this->putJson("/api/campanhas/{$campanha->id}", [
        'titulo' => 'Nova',
        'corpo' => 'x',
        'canais' => ['notificacoes'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertOk();

    $campanha->refresh();
    expect($campanha->titulo)->toBe('Nova');
    expect($campanha->canais)->toBe(['notificacoes']);
});

it('returns 404 when updating a missing campanha', function () {
    actingAsAdmin();

    $this->putJson('/api/campanhas/99999', [
        'titulo' => 'x',
        'corpo' => 'x',
        'canais' => ['whatsapp'],
        'alvo_modo' => 'global',
        'agendamento_tipo' => 'pontual',
    ])->assertNotFound();
});

it('soft-deletes a campanha', function () {
    actingAsAdmin();

    $campanha = createCampanha();

    $this->deleteJson("/api/campanhas/{$campanha->id}")->assertOk();

    $this->assertSoftDeleted('campanhas', ['id' => $campanha->id]);
});
