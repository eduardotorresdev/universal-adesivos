<?php

use App\Models\Pedido;

// Routes already covered by PedidosCartValidationTest:
//   POST /api/carrinhos/validacoes
//   POST /api/pedidos (create guest/auth, stale rejection, validation)
// This file covers the remaining authenticated endpoints.

it('requires auth on all authenticated pedido routes', function () {
    $this->postJson('/api/pedidos/pre')->assertUnauthorized();
    $this->getJson('/api/pedidos/table')->assertUnauthorized();
    $this->getJson('/api/pedidos/1')->assertUnauthorized();
    $this->putJson('/api/pedidos/1')->assertUnauthorized();
    $this->getJson('/api/pedidos/1/total')->assertUnauthorized();
    $this->getJson('/api/pedidos/1/pdf')->assertUnauthorized();
    $this->deleteJson('/api/pedidos/1')->assertUnauthorized();
    $this->postJson('/api/pedidos/1/transicoes')->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// POST /api/pedidos/pre
// ---------------------------------------------------------------------------

it('preCreate creates a pedido with status confirmado for a guest', function () {
    actingAsAdmin();

    $this->postJson('/api/pedidos/pre', [
        'nome' => 'Cliente Manual',
        'telefone' => '(85) 99000-0000',
    ])->assertOk()
        ->assertJsonStructure(['id', 'status'])
        ->assertJsonPath('status', 'confirmado');

    $this->assertDatabaseHas('pedidos', ['nome' => 'Cliente Manual', 'status' => 'confirmado']);
});

it('preCreate creates a pedido linked to an existing usuario', function () {
    $cliente = createCliente();
    actingAsAdmin();

    $this->postJson('/api/pedidos/pre', [
        'usuario_id' => $cliente->id,
    ])->assertOk()
        ->assertJsonPath('usuario_id', $cliente->id);
});

it('preCreate requires nome+telefone when no usuario_id is given', function () {
    actingAsAdmin();

    $this->postJson('/api/pedidos/pre', [])
        ->assertStatus(422);
});

// ---------------------------------------------------------------------------
// GET /api/pedidos/table
// ---------------------------------------------------------------------------

it('table returns paginated pedidos', function () {
    Pedido::create(['nome' => 'A']);
    actingAsAdmin();

    $this->getJson('/api/pedidos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items']);
});

// ---------------------------------------------------------------------------
// GET /api/pedidos/{id}
// ---------------------------------------------------------------------------

it('shows a single pedido with status and usuario', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Teste']);

    $this->getJson("/api/pedidos/{$pedido->id}")
        ->assertOk()
        ->assertJsonPath('id', $pedido->id);
});

it('returns 404 for unknown pedido id on show', function () {
    actingAsAdmin();

    $this->getJson('/api/pedidos/99999')->assertNotFound();
});

// ---------------------------------------------------------------------------
// PUT /api/pedidos/{id}
// ---------------------------------------------------------------------------

it('updates a pedido nome and telefone', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Teste']);

    $this->putJson("/api/pedidos/{$pedido->id}", [
        'nome' => 'Teste Atualizado',
        'telefone' => '(85) 99999-0000',
    ])->assertOk();

    $this->assertDatabaseHas('pedidos', ['id' => $pedido->id, 'nome' => 'Teste Atualizado']);
});

it('put pedido sem nome nem usuario_id retorna 422', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Teste']);

    $this->putJson("/api/pedidos/{$pedido->id}", [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nome', 'telefone']);
});

it('returns 404 when updating a missing pedido', function () {
    actingAsAdmin();

    $this->putJson('/api/pedidos/99999', ['nome' => 'X', 'telefone' => '(85) 99999-0000'])
        ->assertNotFound();
});

// ---------------------------------------------------------------------------
// GET /api/pedidos/{id}/total
// ---------------------------------------------------------------------------

it('returns the total value of a pedido', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Teste']);

    $this->getJson("/api/pedidos/{$pedido->id}/total")
        ->assertOk()
        ->assertJsonStructure(['total']);
});

// ---------------------------------------------------------------------------
// GET /api/pedidos/{id}/pdf
// ---------------------------------------------------------------------------

it('streams a PDF response for an existing pedido', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Teste']);

    // PDF real (sem mock): o controller renderiza e escreve no canvas depois do
    // loadView, e um mock da facade não acompanha essa cadeia.
    $this->getJson("/api/pedidos/{$pedido->id}/pdf")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('returns 404 for pdf of missing pedido', function () {
    actingAsAdmin();

    $this->getJson('/api/pedidos/99999/pdf')->assertNotFound();
});

// ---------------------------------------------------------------------------
// DELETE /api/pedidos/{id}
// ---------------------------------------------------------------------------

it('deletes a pedido', function () {
    actingAsAdmin();
    $pedido = Pedido::create(['nome' => 'Deletar']);

    $this->deleteJson("/api/pedidos/{$pedido->id}")->assertOk();

    $this->assertSoftDeleted('pedidos', ['id' => $pedido->id]);
});
