<?php

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('requires auth on all recomendacao routes', function () {
    $this->getJson('/api/recomendacoes/table')->assertUnauthorized();
    $this->getJson('/api/recomendacoes/1')->assertUnauthorized();
    $this->postJson('/api/recomendacoes')->assertUnauthorized();
    $this->putJson('/api/recomendacoes/1')->assertUnauthorized();
    $this->deleteJson('/api/recomendacoes/1')->assertUnauthorized();
});

it('rejects a cliente (non-admin) token on recomendacao routes', function () {
    actingAsCliente();

    $this->postJson('/api/recomendacoes', ['gatilho_tipo' => 'global'])->assertForbidden();
    $this->getJson('/api/recomendacoes/table')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Leitura
// ---------------------------------------------------------------------------

it('lists recomendacoes for admin', function () {
    actingAsAdmin();

    createRecomendacao();
    createRecomendacao();

    $this->getJson('/api/recomendacoes')
        ->assertOk()
        ->assertJsonCount(2);
});

it('paginates recomendacoes via table endpoint', function () {
    actingAsAdmin();

    createRecomendacao();

    $this->getJson('/api/recomendacoes/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('shows a single recomendacao by id', function () {
    actingAsAdmin();

    $recomendacao = createRecomendacao();

    $this->getJson("/api/recomendacoes/{$recomendacao->id}")
        ->assertOk()
        ->assertJsonPath('id', $recomendacao->id)
        // show carrega as relações — o form de edição e o cabeçalho do detalhe
        // dependem dos nomes de produto já resolvidos ao abrir a regra.
        ->assertJsonPath('produto_gatilho.title', 'Gatilho Padrão')
        ->assertJsonPath('produto_recomendado.title', 'Recomendado Padrão');
});

it('returns 404 for unknown recomendacao id', function () {
    actingAsAdmin();

    $this->getJson('/api/recomendacoes/99999')->assertNotFound();
});

// ---------------------------------------------------------------------------
// Criação por gatilho
// ---------------------------------------------------------------------------

it('creates a produto-trigger recomendacao', function () {
    actingAsAdmin();

    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
        'gatilho_categoria_id' => null,
    ]);
});

it('creates a categoria-trigger recomendacao', function () {
    actingAsAdmin();

    ['categoria' => $categoria] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'categoria',
        'gatilho_categoria_id' => $categoria->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'gatilho_tipo' => 'categoria',
        'gatilho_categoria_id' => $categoria->id,
        'gatilho_produto_id' => null,
    ]);
});

it('creates a global recomendacao', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'global',
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'gatilho_tipo' => 'global',
        'gatilho_produto_id' => null,
        'gatilho_categoria_id' => null,
    ]);
});

it('defaults prioridade to 0 and ativo to true', function () {
    actingAsAdmin();

    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'gatilho_produto_id' => $gatilho->id,
        'prioridade' => 0,
        'ativo' => 1,
    ]);
});

it('allows two rules for the same trigger', function () {
    actingAsAdmin();

    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendadoA] = makeCatalogProduct();
    ['produto' => $recomendadoB] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendadoA->id,
        'prioridade' => 1,
    ])->assertOk();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendadoB->id,
        'prioridade' => 2,
    ])->assertOk();

    $this->assertDatabaseCount('recomendacoes', 2);
});

// ---------------------------------------------------------------------------
// Validação por gatilho_tipo
// ---------------------------------------------------------------------------

it('rejects produto trigger without gatilho_produto_id', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'produto_recomendado_id' => $recomendado->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['gatilho_produto_id']);
});

it('rejects categoria trigger without gatilho_categoria_id', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'categoria',
        'produto_recomendado_id' => $recomendado->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['gatilho_categoria_id']);
});

it('rejects gatilho_tipo outside the enum', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'xpto',
        'produto_recomendado_id' => $recomendado->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['gatilho_tipo']);
});

it('rejects missing produto_recomendado_id', function () {
    actingAsAdmin();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'global',
    ])->assertStatus(422)->assertJsonValidationErrors(['produto_recomendado_id']);
});

it('rejects produto_recomendado_id that does not exist', function () {
    actingAsAdmin();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'global',
        'produto_recomendado_id' => 99999,
    ])->assertStatus(422)->assertJsonValidationErrors(['produto_recomendado_id']);
});

it('rejects gatilho_produto_id that does not exist', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => 99999,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['gatilho_produto_id']);
});

it('rejects gatilho_categoria_id that does not exist', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'categoria',
        'gatilho_categoria_id' => 99999,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['gatilho_categoria_id']);
});

it('rejects prioridade below zero', function () {
    actingAsAdmin();

    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
        'prioridade' => -1,
    ])->assertStatus(422)->assertJsonValidationErrors(['prioridade']);
});

// ---------------------------------------------------------------------------
// Self-recommendation guard (D3)
// ---------------------------------------------------------------------------

it('rejects a produto rule that recommends its own trigger product', function () {
    actingAsAdmin();

    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $gatilho->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['produto_recomendado_id']);
});

it('allows recommending the same product id under a global rule', function () {
    actingAsAdmin();

    ['produto' => $produto] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'global',
        'produto_recomendado_id' => $produto->id,
    ])->assertOk();
});

// ---------------------------------------------------------------------------
// Zero-out server-side (espelha D2 do Brinde)
// ---------------------------------------------------------------------------

it('nulls stray gatilho_categoria_id on a produto rule', function () {
    actingAsAdmin();

    ['produto' => $gatilho, 'categoria' => $categoria] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'gatilho_categoria_id' => $categoria->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'gatilho_produto_id' => $gatilho->id,
        'gatilho_categoria_id' => null,
    ]);
});

it('nulls stray gatilho_produto_id on a categoria rule', function () {
    actingAsAdmin();

    ['categoria' => $categoria] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'categoria',
        'gatilho_categoria_id' => $categoria->id,
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'gatilho_categoria_id' => $categoria->id,
        'gatilho_produto_id' => null,
    ]);
});

it('nulls both gatilho ids on a global rule', function () {
    actingAsAdmin();

    ['produto' => $gatilho, 'categoria' => $categoria] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $this->postJson('/api/recomendacoes', [
        'gatilho_tipo' => 'global',
        'gatilho_produto_id' => $gatilho->id,
        'gatilho_categoria_id' => $categoria->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', [
        'produto_recomendado_id' => $recomendado->id,
        'gatilho_produto_id' => null,
        'gatilho_categoria_id' => null,
    ]);
});

// ---------------------------------------------------------------------------
// Update / desativar (D1) / delete
// ---------------------------------------------------------------------------

it('updates a recomendacao prioridade', function () {
    actingAsAdmin();

    $recomendacao = createRecomendacao();

    $this->putJson("/api/recomendacoes/{$recomendacao->id}", [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $recomendacao->gatilho_produto_id,
        'produto_recomendado_id' => $recomendacao->produto_recomendado_id,
        'prioridade' => 5,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', ['id' => $recomendacao->id, 'prioridade' => 5]);
});

it('deactivates a recomendacao via ativo=false update', function () {
    actingAsAdmin();

    $recomendacao = createRecomendacao();

    $this->putJson("/api/recomendacoes/{$recomendacao->id}", [
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $recomendacao->gatilho_produto_id,
        'produto_recomendado_id' => $recomendacao->produto_recomendado_id,
        'ativo' => false,
    ])->assertOk();

    $this->assertDatabaseHas('recomendacoes', ['id' => $recomendacao->id, 'ativo' => 0]);
});

it('returns 404 when updating a missing recomendacao', function () {
    actingAsAdmin();

    ['produto' => $recomendado] = makeCatalogProduct();

    $this->putJson('/api/recomendacoes/99999', [
        'gatilho_tipo' => 'global',
        'produto_recomendado_id' => $recomendado->id,
    ])->assertNotFound();
});

it('soft-deletes a recomendacao', function () {
    actingAsAdmin();

    $recomendacao = createRecomendacao();

    $this->deleteJson("/api/recomendacoes/{$recomendacao->id}")->assertOk();

    $this->assertSoftDeleted('recomendacoes', ['id' => $recomendacao->id]);
});

// ---------------------------------------------------------------------------
// Telemetria intocada nesta leva (D2)
// ---------------------------------------------------------------------------

it('does not write to recomendacao_eventos when creating a recomendacao', function () {
    actingAsAdmin();

    createRecomendacao();

    $this->assertDatabaseCount('recomendacao_eventos', 0);
});

// ---------------------------------------------------------------------------
// Pedido value semantics (AC — acessor ignora recomendacao_id)
// ---------------------------------------------------------------------------

it('pedido subtotal and total ignore the recomendacao_id origin flag', function () {
    $catalog = makeCatalogProduct();
    $tipo = $catalog['tipo'];
    $recomendacao = createRecomendacao();

    $pedido = \App\Models\Pedido::create([]);

    $comRecomendacao = \App\Models\PedidoProduto::create([
        'title' => 'Produto com origem',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 2,
        'pedido_id' => $pedido->id,
        'recomendacao_id' => $recomendacao->id,
    ]);
    $comRecomendacao->quantidades()->create([
        'prev_price' => null,
        'price' => 10.0,
        'quantidade_tipo_id' => $tipo->id,
        'quantidade' => 2,
        'produto_id' => $comRecomendacao->id,
    ]);

    $semRecomendacao = \App\Models\PedidoProduto::create([
        'title' => 'Produto sem origem',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 1,
        'pedido_id' => $pedido->id,
    ]);
    $semRecomendacao->quantidades()->create([
        'prev_price' => null,
        'price' => 10.0,
        'quantidade_tipo_id' => $tipo->id,
        'quantidade' => 1,
        'produto_id' => $semRecomendacao->id,
    ]);

    $pedido = $pedido->fresh();

    expect($pedido->subtotal)->toBe(30.0)
        ->and($pedido->total)->toBe(30.0);
});
