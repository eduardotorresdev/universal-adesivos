<?php

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('requires auth on all cupom routes', function () {
    $this->getJson('/api/cupons/table')->assertUnauthorized();
    $this->getJson('/api/cupons/1')->assertUnauthorized();
    $this->postJson('/api/cupons')->assertUnauthorized();
    $this->putJson('/api/cupons/1')->assertUnauthorized();
    $this->deleteJson('/api/cupons/1')->assertUnauthorized();
});

it('rejects a cliente (non-admin) token on cupom routes', function () {
    actingAsCliente();

    $this->postJson('/api/cupons', ['codigo' => 'X', 'tipo' => 'percent', 'valor' => 10])
        ->assertForbidden();

    $this->getJson('/api/cupons/table')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Leitura
// ---------------------------------------------------------------------------

it('lists cupons for admin', function () {
    actingAsAdmin();

    createCupom(['codigo' => 'MOTO10']);
    createCupom(['codigo' => 'CARRO20']);

    $this->getJson('/api/cupons')
        ->assertOk()
        ->assertJsonCount(2);
});

it('paginates cupons via table endpoint', function () {
    actingAsAdmin();

    createCupom(['codigo' => 'MOTO10']);

    $this->getJson('/api/cupons/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('shows a single cupom by id', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'MOTO10']);

    $this->getJson("/api/cupons/{$cupom->id}")
        ->assertOk()
        ->assertJsonPath('id', $cupom->id)
        ->assertJsonPath('codigo', 'MOTO10');
});

it('returns 404 for unknown cupom id', function () {
    actingAsAdmin();

    $this->getJson('/api/cupons/99999')->assertNotFound();
});

// ---------------------------------------------------------------------------
// Criação + normalização
// ---------------------------------------------------------------------------

it('creates a percent cupom and normalizes codigo to uppercase without spaces', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', [
        'codigo' => ' moto 10 ',
        'tipo' => 'percent',
        'valor' => 10,
    ])->assertOk();

    $this->assertDatabaseHas('cupons', [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10.00,
    ]);
});

it('creates a fixed cupom with decimal valor', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', [
        'codigo' => 'FIXO15',
        'tipo' => 'fixed',
        'valor' => 15.5,
    ])->assertOk();

    $this->assertDatabaseHas('cupons', ['codigo' => 'FIXO15', 'valor' => 15.50]);
});

it('creates cupom defaulting ativo to true', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
    ])->assertOk();

    $this->assertDatabaseHas('cupons', ['codigo' => 'MOTO10', 'ativo' => 1]);
});

// ---------------------------------------------------------------------------
// Validação
// ---------------------------------------------------------------------------

it('rejects creating cupom with missing required fields', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['codigo', 'tipo', 'valor']);
});

it('rejects percent cupom with valor above 100', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', ['codigo' => 'MOTO10', 'tipo' => 'percent', 'valor' => 150])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['valor']);
});

it('rejects percent cupom with fractional valor', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', ['codigo' => 'MOTO10', 'tipo' => 'percent', 'valor' => 12.5])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['valor']);
});

it('rejects cupom with valor of zero', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', ['codigo' => 'FIXO0', 'tipo' => 'fixed', 'valor' => 0])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['valor']);
});

it('rejects cupom with tipo outside the enum', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', ['codigo' => 'MOTO10', 'tipo' => 'xpto', 'valor' => 10])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['tipo']);
});

it('rejects negative valor_minimo', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
        'valor_minimo' => -5,
    ])->assertStatus(422)->assertJsonValidationErrors(['valor_minimo']);
});

it('rejects usos_por_cliente below one', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
        'usos_por_cliente' => 0,
    ])->assertStatus(422)->assertJsonValidationErrors(['usos_por_cliente']);
});

it('rejects codigo with invalid characters', function () {
    actingAsAdmin();

    $this->postJson('/api/cupons', ['codigo' => 'MOTO-10!', 'tipo' => 'percent', 'valor' => 10])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['codigo']);
});

// ---------------------------------------------------------------------------
// Unicidade + soft-delete
// ---------------------------------------------------------------------------

it('rejects duplicate codigo among active cupons', function () {
    actingAsAdmin();

    createCupom(['codigo' => 'MOTO10']);

    $this->postJson('/api/cupons', ['codigo' => 'moto10', 'tipo' => 'percent', 'valor' => 10])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['codigo']);
});

it('allows reusing the codigo of a soft-deleted cupom', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'MOTO10']);
    $this->deleteJson("/api/cupons/{$cupom->id}")->assertOk();

    $this->postJson('/api/cupons', ['codigo' => 'MOTO10', 'tipo' => 'percent', 'valor' => 10])
        ->assertOk();

    $this->assertDatabaseCount('cupons', 2);
});

// ---------------------------------------------------------------------------
// Update / ativar-desativar
// ---------------------------------------------------------------------------

it('updates a cupom valor', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'MOTO10']);

    $this->putJson("/api/cupons/{$cupom->id}", [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 20,
    ])->assertOk();

    $this->assertDatabaseHas('cupons', ['id' => $cupom->id, 'valor' => 20.00]);
});

it('deactivates a cupom via ativo=false update', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'MOTO10']);

    $this->putJson("/api/cupons/{$cupom->id}", [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
        'ativo' => false,
    ])->assertOk();

    $this->assertDatabaseHas('cupons', ['id' => $cupom->id, 'ativo' => 0]);
});

it('returns 404 when updating a missing cupom', function () {
    actingAsAdmin();

    $this->putJson('/api/cupons/99999', [
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
    ])->assertNotFound();
});

// ---------------------------------------------------------------------------
// Delete
// ---------------------------------------------------------------------------

it('soft-deletes a cupom', function () {
    actingAsAdmin();

    $cupom = createCupom(['codigo' => 'MOTO10']);

    $this->deleteJson("/api/cupons/{$cupom->id}")->assertOk();

    $this->assertSoftDeleted('cupons', ['id' => $cupom->id]);
});
