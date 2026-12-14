<?php

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('requires auth on all brinde routes', function () {
    $this->getJson('/api/brindes/table')->assertUnauthorized();
    $this->getJson('/api/brindes/1')->assertUnauthorized();
    $this->postJson('/api/brindes')->assertUnauthorized();
    $this->putJson('/api/brindes/1')->assertUnauthorized();
    $this->deleteJson('/api/brindes/1')->assertUnauthorized();
});

it('rejects a cliente (non-admin) token on brinde routes', function () {
    actingAsCliente();

    $this->postJson('/api/brindes', ['nome' => 'X'])->assertForbidden();
    $this->getJson('/api/brindes/table')->assertForbidden();
});

// ---------------------------------------------------------------------------
// Leitura
// ---------------------------------------------------------------------------

it('lists brindes for admin', function () {
    actingAsAdmin();

    createBrinde();
    createBrinde();

    $this->getJson('/api/brindes')
        ->assertOk()
        ->assertJsonCount(2);
});

it('paginates brindes via table endpoint', function () {
    actingAsAdmin();

    createBrinde();

    $this->getJson('/api/brindes/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('shows a single brinde by id', function () {
    actingAsAdmin();

    $brinde = createBrinde(['nome' => 'Adesivo grátis']);

    $this->getJson("/api/brindes/{$brinde->id}")
        ->assertOk()
        ->assertJsonPath('id', $brinde->id)
        ->assertJsonPath('nome', 'Adesivo grátis');
});

it('returns 404 for unknown brinde id', function () {
    actingAsAdmin();

    $this->getJson('/api/brindes/99999')->assertNotFound();
});

it('loads categoria/produto gatilho and produto brinde relations on index', function () {
    actingAsAdmin();

    ['produto' => $brindeProd] = makeCatalogProduct(['title' => 'Chaveiro']);
    ['produto' => $gatilho, 'categoria' => $cat] = makeCatalogProduct(['title' => 'Capacete']);

    createBrinde([
        'condicao_tipo' => 'valor_categoria',
        'condicao_valor' => 100,
        'condicao_categoria_id' => $cat->id,
        'brinde_produto_id' => $brindeProd->id,
    ]);
    createBrinde([
        'condicao_tipo' => 'produto_gatilho',
        'condicao_valor' => null,
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 2,
        'brinde_produto_id' => $brindeProd->id,
    ]);

    // index ordena por id desc: o produto_gatilho (criado por último) vem primeiro.
    $this->getJson('/api/brindes')
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.produto_gatilho.title', 'Capacete')
        ->assertJsonPath('0.produto_brinde.title', 'Chaveiro')
        ->assertJsonPath('1.categoria_gatilho.id', $cat->id)
        ->assertJsonPath('1.produto_brinde.title', 'Chaveiro');
});

it('loads relations on the table endpoint', function () {
    actingAsAdmin();

    ['produto' => $brindeProd] = makeCatalogProduct(['title' => 'Chaveiro']);
    ['produto' => $gatilho] = makeCatalogProduct(['title' => 'Capacete']);

    createBrinde([
        'condicao_tipo' => 'produto_gatilho',
        'condicao_valor' => null,
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 2,
        'brinde_produto_id' => $brindeProd->id,
    ]);

    $this->getJson('/api/brindes/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonPath('records.0.produto_gatilho.title', 'Capacete')
        ->assertJsonPath('records.0.produto_brinde.title', 'Chaveiro');
});

it('loads relations on show for the edit form', function () {
    actingAsAdmin();

    ['produto' => $brindeProd] = makeCatalogProduct(['title' => 'Chaveiro']);
    ['produto' => $gatilho] = makeCatalogProduct(['title' => 'Capacete']);

    $brinde = createBrinde([
        'condicao_tipo' => 'produto_gatilho',
        'condicao_valor' => null,
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 2,
        'brinde_produto_id' => $brindeProd->id,
    ]);

    $this->getJson("/api/brindes/{$brinde->id}")
        ->assertOk()
        ->assertJsonPath('produto_gatilho.title', 'Capacete')
        ->assertJsonPath('produto_brinde.title', 'Chaveiro');
});

// ---------------------------------------------------------------------------
// Criação (um por gatilho)
// ---------------------------------------------------------------------------

it('creates a valor_total brinde', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250.00,
        'condicao_categoria_id' => null,
    ]);
});

it('creates a valor_categoria brinde', function () {
    actingAsAdmin();

    ['produto' => $p, 'categoria' => $c] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'Adesivo grátis por categoria',
        'condicao_tipo' => 'valor_categoria',
        'condicao_valor' => 100,
        'condicao_categoria_id' => $c->id,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'Adesivo grátis por categoria',
        'condicao_categoria_id' => $c->id,
        'condicao_produto_id' => null,
    ]);
});

it('creates a produto_gatilho brinde', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'Leve 3 e ganhe',
        'condicao_tipo' => 'produto_gatilho',
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 3,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'Leve 3 e ganhe',
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 3,
        'condicao_valor' => null,
    ]);
});

it('defaults brinde_quantidade to 1, prioridade to 0 and ativo to true', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'Chaveiro grátis',
        'brinde_quantidade' => 1,
        'prioridade' => 0,
        'ativo' => 1,
    ]);
});

// ---------------------------------------------------------------------------
// Validação por condicao_tipo
// ---------------------------------------------------------------------------

it('rejects valor_total without condicao_valor', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_valor']);
});

it('rejects valor_total with condicao_valor explicitly null', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => null,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_valor']);
});

it('rejects valor_categoria without condicao_categoria_id', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_categoria',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_categoria_id']);
});

it('rejects produto_gatilho without condicao_produto_id', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'produto_gatilho',
        'condicao_quantidade' => 2,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_produto_id']);
});

it('rejects produto_gatilho without condicao_quantidade', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'produto_gatilho',
        'condicao_produto_id' => $gatilho->id,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_quantidade']);
});

it('rejects condicao_tipo outside the enum', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'xpto',
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_tipo']);
});

it('rejects publico outside the enum', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'xpto',
    ])->assertStatus(422)->assertJsonValidationErrors(['publico']);
});

it('rejects missing brinde_produto_id', function () {
    actingAsAdmin();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['brinde_produto_id']);
});

it('rejects brinde_produto_id that does not exist', function () {
    actingAsAdmin();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => 99999,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['brinde_produto_id']);
});

it('rejects condicao_categoria_id that does not exist', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_categoria',
        'condicao_valor' => 100,
        'condicao_categoria_id' => 99999,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['condicao_categoria_id']);
});

it('rejects limite_total below one', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
        'limite_total' => 0,
    ])->assertStatus(422)->assertJsonValidationErrors(['limite_total']);
});

it('rejects brinde_quantidade below one', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
        'brinde_quantidade' => 0,
    ])->assertStatus(422)->assertJsonValidationErrors(['brinde_quantidade']);
});

it('rejects missing nome', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertStatus(422)->assertJsonValidationErrors(['nome']);
});

// ---------------------------------------------------------------------------
// Zero-out server-side (D2)
// ---------------------------------------------------------------------------

it('nulls stray condicao_categoria_id, condicao_produto_id and condicao_quantidade on a valor_total brinde', function () {
    actingAsAdmin();

    ['produto' => $p, 'categoria' => $c] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'condicao_categoria_id' => $c->id,
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 3,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'X',
        'condicao_categoria_id' => null,
        'condicao_produto_id' => null,
        'condicao_quantidade' => null,
    ]);
});

it('nulls stray condicao_valor on a produto_gatilho brinde', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'produto_gatilho',
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 2,
        'condicao_valor' => 999,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'X',
        'condicao_valor' => null,
    ]);
});

it('nulls stray condicao_produto_id and condicao_quantidade on a valor_categoria brinde', function () {
    actingAsAdmin();

    ['produto' => $p, 'categoria' => $c] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_categoria',
        'condicao_valor' => 100,
        'condicao_categoria_id' => $c->id,
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 3,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'X',
        'condicao_produto_id' => null,
        'condicao_quantidade' => null,
    ]);
});

it('nulls stray condicao_categoria_id on a produto_gatilho brinde', function () {
    actingAsAdmin();

    ['produto' => $p, 'categoria' => $c] = makeCatalogProduct();
    ['produto' => $gatilho] = makeCatalogProduct();

    $this->postJson('/api/brindes', [
        'nome' => 'X',
        'condicao_tipo' => 'produto_gatilho',
        'condicao_produto_id' => $gatilho->id,
        'condicao_quantidade' => 2,
        'condicao_categoria_id' => $c->id,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertOk();

    $this->assertDatabaseHas('brindes', [
        'nome' => 'X',
        'condicao_categoria_id' => null,
    ]);
});

// ---------------------------------------------------------------------------
// Update / desativar (D1) / delete
// ---------------------------------------------------------------------------

it('updates a brinde prioridade', function () {
    actingAsAdmin();

    $brinde = createBrinde();

    $this->putJson("/api/brindes/{$brinde->id}", [
        'nome' => $brinde->nome,
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $brinde->brinde_produto_id,
        'publico' => 'ambos',
        'prioridade' => 5,
    ])->assertOk();

    $this->assertDatabaseHas('brindes', ['id' => $brinde->id, 'prioridade' => 5]);
});

it('deactivates a brinde via ativo=false update', function () {
    actingAsAdmin();

    $brinde = createBrinde();

    $this->putJson("/api/brindes/{$brinde->id}", [
        'nome' => $brinde->nome,
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $brinde->brinde_produto_id,
        'publico' => 'ambos',
        'ativo' => false,
    ])->assertOk();

    $this->assertDatabaseHas('brindes', ['id' => $brinde->id, 'ativo' => 0]);
});

it('returns 404 when updating a missing brinde', function () {
    actingAsAdmin();

    ['produto' => $p] = makeCatalogProduct();

    $this->putJson('/api/brindes/99999', [
        'nome' => 'X',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->assertNotFound();
});

it('soft-deletes a brinde', function () {
    actingAsAdmin();

    $brinde = createBrinde();

    $this->deleteJson("/api/brindes/{$brinde->id}")->assertOk();

    $this->assertSoftDeleted('brindes', ['id' => $brinde->id]);
});

// ---------------------------------------------------------------------------
// brinde_resgates (append-only, populada só no #88 — aqui só existe a tabela)
// ---------------------------------------------------------------------------

it('does not write to brinde_resgates when creating a brinde', function () {
    actingAsAdmin();

    createBrinde();

    $this->assertDatabaseCount('brinde_resgates', 0);
});

// ---------------------------------------------------------------------------
// Validade no fuso de Brasília (#116)
// ---------------------------------------------------------------------------

it('rejeita validade anterior ao hoje de Brasília ao criar e aceita o próprio hoje às 22h', function () {
    actingAsAdmin();
    ['produto' => $p] = makeCatalogProduct();
    // 22h de Brasília de 20/12 = 01h UTC de 21/12: o hoje é 20/12.
    $this->travelTo(\Carbon\Carbon::parse('2026-12-20 22:00', 'America/Sao_Paulo'));

    $payload = [
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ];

    $this->postJson('/api/brindes', $payload + ['validade' => '2026-12-19'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['validade' => 'A validade não pode ser anterior a hoje.']);

    $this->postJson('/api/brindes', $payload + ['validade' => '2026-12-20'])->assertOk();
});

it('aceita editar um brinde vencido sem mexer na validade, mas não trocar para outra data passada', function () {
    actingAsAdmin();
    $brinde = createBrinde(['validade' => '2026-12-01']);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-20 12:00', 'America/Sao_Paulo'));

    $payload = [
        'nome' => 'Renomeado',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $brinde->brinde_produto_id,
        'publico' => 'ambos',
    ];

    $this->putJson("/api/brindes/{$brinde->id}", $payload + ['validade' => '2026-12-01'])->assertOk();

    $this->putJson("/api/brindes/{$brinde->id}", $payload + ['validade' => '2026-12-02'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('validade');
});
