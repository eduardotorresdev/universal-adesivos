<?php

use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\QuantidadeProduto;
use App\Models\QuantidadeTipo;

it('requires auth on all pedido-produto routes', function () {
    $this->postJson('/api/pedidos/1/produtos')->assertUnauthorized();
    $this->getJson('/api/pedidos/1/produtos/table')->assertUnauthorized();
    $this->patchJson('/api/pedidos/produtos/1')->assertUnauthorized();
    $this->deleteJson('/api/pedidos/produtos/1')->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// POST /api/pedidos/{id}/produtos
// ---------------------------------------------------------------------------

it('adds a new produto to a pedido', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $catalog = makeCatalogProduct(['foto' => true]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);

    $this->postJson("/api/pedidos/{$pedido->id}/produtos", [
        'produto_id' => $produto->id,
        'quantidade' => 1,
        'quantidade_produto_id' => $quantidade->id,
    ])->assertOk()
        ->assertJsonStructure(['message', 'produto']);

    $this->assertDatabaseHas('pedido_produtos', ['pedido_id' => $pedido->id, 'original_id' => $produto->id]);
});

it('increments quantity when same product title already exists in the pedido', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $catalog = makeCatalogProduct(['foto' => true]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);

    PedidoProduto::create([
        'pedido_id' => $pedido->id,
        'original_id' => $produto->id,
        'title' => $produto->title,
        'categoria_id' => $produto->categoria_id,
        'quantidade' => 2,
    ]);

    $this->postJson("/api/pedidos/{$pedido->id}/produtos", [
        'produto_id' => $produto->id,
        'quantidade' => 1,
        'quantidade_produto_id' => $quantidade->id,
    ])->assertOk();

    $this->assertDatabaseHas('pedido_produtos', ['pedido_id' => $pedido->id, 'quantidade' => 3]);
    $this->assertDatabaseCount('pedido_produtos', 1);
});

it('returns 404 when the pedido is not found', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/pedidos/99999/produtos', [
        'produto_id' => $produto->id,
        'quantidade' => 1,
        'quantidade_produto_id' => $quantidade->id,
    ])->assertNotFound();
});

it('returns 422 when produto_id is invalid', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);

    $this->postJson("/api/pedidos/{$pedido->id}/produtos", [
        'produto_id' => 99999,
        'quantidade' => 1,
        'quantidade_produto_id' => 99999,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['produto_id', 'quantidade_produto_id']);
});

// ---------------------------------------------------------------------------
// GET /api/pedidos/{id}/produtos/table
// ---------------------------------------------------------------------------

it('returns table of pedido produtos filtered by pedido_id', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n}', 'slug' => uniqid('un-')]);
    $item = PedidoProduto::create([
        'pedido_id' => $pedido->id,
        'original_id' => 1,
        'title' => 'Produto X',
        'categoria_id' => 1,
        'quantidade' => 1,
    ]);
    // PedidoProduto::price accessor requires a morphOne QuantidadeProduto record
    $item->Quantidades()->create([
        'price' => 10.00,
        'quantidade' => 1,
        'quantidade_tipo_id' => $tipo->id,
    ]);

    $this->getJson("/api/pedidos/{$pedido->id}/produtos/table?offset=0&limit=10&orderColumn=id&orderDir=desc")
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

// ---------------------------------------------------------------------------
// PATCH /api/pedidos/produtos/{id}
// ---------------------------------------------------------------------------

it('updates the quantity of a pedido produto', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);
    $item = PedidoProduto::create([
        'pedido_id' => $pedido->id,
        'original_id' => 1,
        'title' => 'Item',
        'categoria_id' => 1,
        'quantidade' => 1,
    ]);

    $this->patchJson("/api/pedidos/produtos/{$item->id}", ['quantidade' => 5])
        ->assertOk();

    $this->assertDatabaseHas('pedido_produtos', ['id' => $item->id, 'quantidade' => 5]);
});

it('returns 422 when quantidade is missing on update', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);
    $item = PedidoProduto::create([
        'pedido_id' => $pedido->id,
        'original_id' => 1,
        'title' => 'Item',
        'categoria_id' => 1,
        'quantidade' => 1,
    ]);

    $this->patchJson("/api/pedidos/produtos/{$item->id}", [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['quantidade']);
});

it('returns 404 when updating a missing pedido produto', function () {
    actingAsAdmin();

    $this->patchJson('/api/pedidos/produtos/99999', ['quantidade' => 1])->assertNotFound();
});

// ---------------------------------------------------------------------------
// DELETE /api/pedidos/produtos/{id}
// ---------------------------------------------------------------------------

it('deletes a pedido produto', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $pedido = Pedido::create(['nome' => 'Teste', 'status_id' => 3]);
    $item = PedidoProduto::create([
        'pedido_id' => $pedido->id,
        'original_id' => 1,
        'title' => 'Item',
        'categoria_id' => 1,
        'quantidade' => 1,
    ]);

    $this->deleteJson("/api/pedidos/produtos/{$item->id}")->assertOk();

    $this->assertSoftDeleted('pedido_produtos', ['id' => $item->id]);
});

it('returns 404 when deleting a missing pedido produto', function () {
    actingAsAdmin();

    $this->deleteJson('/api/pedidos/produtos/99999')->assertNotFound();
});
