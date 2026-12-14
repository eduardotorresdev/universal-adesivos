<?php

use App\Models\Produto;
use App\Models\Segmento;
use App\Models\Usuario;

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('requires auth on segmento routes', function () {
    $this->getJson('/api/segmentos')->assertUnauthorized();
    $this->getJson('/api/segmentos/table')->assertUnauthorized();
    $this->postJson('/api/segmentos')->assertUnauthorized();
});

it('rejects a cliente (non-admin) token on segmento write routes', function () {
    actingAsCliente();

    $this->postJson('/api/segmentos', ['nome' => 'Revenda SP'])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// CRUD
// ---------------------------------------------------------------------------

it('creates a segmento defaulting ativo to true', function () {
    actingAsAdmin();

    $this->postJson('/api/segmentos', ['nome' => 'Revenda SP'])->assertOk();

    $this->assertDatabaseHas('segmentos', ['nome' => 'Revenda SP', 'ativo' => 1]);
});

it('rejects creating a segmento without nome', function () {
    actingAsAdmin();

    $this->postJson('/api/segmentos', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nome']);
});

it('allows duplicate nomes (nome is not unique)', function () {
    actingAsAdmin();

    $this->postJson('/api/segmentos', ['nome' => 'Revenda SP'])->assertOk();
    $this->postJson('/api/segmentos', ['nome' => 'Revenda SP'])->assertOk();

    $this->assertDatabaseCount('segmentos', 2);
});

it('lists all segmentos', function () {
    actingAsAdmin();

    createSegmento(['nome' => 'A']);
    createSegmento(['nome' => 'B']);

    $this->getJson('/api/segmentos')
        ->assertOk()
        ->assertJsonCount(2);
});

it('paginates segmentos via table endpoint', function () {
    actingAsAdmin();

    createSegmento(['nome' => 'A']);

    $this->getJson('/api/segmentos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('includes clientes_count and produtos_count on index and table listings', function () {
    actingAsAdmin();

    $segmento = createSegmento(['nome' => 'Com Contagens']);
    $segmento->clientes()->attach([createCliente()->id, createCliente()->id]);
    $segmento->produtos()->attach(createCatalogProduto('Produto Vinculado')->id);

    $this->getJson('/api/segmentos')
        ->assertOk()
        ->assertJsonPath('0.clientes_count', 2)
        ->assertJsonPath('0.produtos_count', 1);

    $this->getJson('/api/segmentos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonPath('records.0.clientes_count', 2)
        ->assertJsonPath('records.0.produtos_count', 1)
        ->assertJsonPath('total_items', 1);
});

it('table filters segmentos by search on nome', function () {
    actingAsAdmin();

    createSegmento(['nome' => 'Revenda SP']);
    createSegmento(['nome' => 'Atacado RJ']);

    $this->getJson('/api/segmentos/table?offset=0&limit=10&orderColumn=id&orderDir=desc&search=Revenda')
        ->assertOk()
        ->assertJsonPath('total_items', 1)
        ->assertJsonPath('records.0.nome', 'Revenda SP');
});

it('updates nome and ativo', function () {
    actingAsAdmin();

    $segmento = createSegmento(['nome' => 'Antigo', 'ativo' => true]);

    $this->putJson("/api/segmentos/{$segmento->id}", ['nome' => 'Novo', 'ativo' => false])
        ->assertOk();

    $this->assertDatabaseHas('segmentos', ['id' => $segmento->id, 'nome' => 'Novo', 'ativo' => 0]);
});

it('shows a segmento with clientes and produtos counts', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $segmento->clientes()->attach([createCliente()->id, createCliente()->id]);
    $segmento->produtos()->attach(createCatalogProduto('Adesivo Exclusivo')->id);

    $this->getJson("/api/segmentos/{$segmento->id}")
        ->assertOk()
        ->assertJsonPath('clientes_count', 2)
        ->assertJsonPath('produtos_count', 1);
});

// ---------------------------------------------------------------------------
// Exclusão / regra 409
// ---------------------------------------------------------------------------

it('soft-deletes a segmento without produtos', function () {
    actingAsAdmin();

    $segmento = createSegmento();

    $this->deleteJson("/api/segmentos/{$segmento->id}")->assertOk();

    $this->assertSoftDeleted('segmentos', ['id' => $segmento->id]);
});

it('returns 409 when deleting a segmento with a produto vinculado', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $segmento->produtos()->attach(createCatalogProduto('Adesivo Exclusivo')->id);

    $this->deleteJson("/api/segmentos/{$segmento->id}")->assertStatus(409);

    $this->assertDatabaseHas('segmentos', ['id' => $segmento->id, 'deleted_at' => null]);
});

it('allows deleting a segmento that only has clientes', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $segmento->clientes()->attach(createCliente()->id);

    $this->deleteJson("/api/segmentos/{$segmento->id}")->assertOk();

    $this->assertSoftDeleted('segmentos', ['id' => $segmento->id]);
});

// ---------------------------------------------------------------------------
// Roster (Cliente)
// ---------------------------------------------------------------------------

it('adds a cliente to the roster', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $cliente = createCliente();

    $this->postJson("/api/segmentos/{$segmento->id}/clientes", ['cliente_id' => $cliente->id])
        ->assertOk();

    $this->assertDatabaseHas('segmento_usuario', [
        'segmento_id' => $segmento->id,
        'usuario_id' => $cliente->id,
    ]);
});

it('rejects adding a non-cliente to the roster with 422', function () {
    actingAsAdmin();

    $segmento = createSegmento();

    $admin = createAdminUser();
    $contato = Usuario::create([
        'tipo_id' => 3,
        'status_id' => 1,
        'nome' => 'Contato',
        'email' => uniqid('contato-').'@example.test',
        'senha' => 'secret123',
    ]);

    $this->postJson("/api/segmentos/{$segmento->id}/clientes", ['cliente_id' => $admin->id])
        ->assertStatus(422);
    $this->postJson("/api/segmentos/{$segmento->id}/clientes", ['cliente_id' => $contato->id])
        ->assertStatus(422);

    $this->assertDatabaseCount('segmento_usuario', 0);
});

it('is idempotent when adding a duplicate cliente to the roster', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $cliente = createCliente();

    $this->postJson("/api/segmentos/{$segmento->id}/clientes", ['cliente_id' => $cliente->id])->assertOk();
    $this->postJson("/api/segmentos/{$segmento->id}/clientes", ['cliente_id' => $cliente->id])->assertOk();

    $this->assertDatabaseCount('segmento_usuario', 1);
});

it('removes a cliente from the roster', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $cliente = createCliente();
    $segmento->clientes()->attach($cliente->id);

    $this->deleteJson("/api/segmentos/{$segmento->id}/clientes/{$cliente->id}")->assertOk();

    $this->assertDatabaseMissing('segmento_usuario', [
        'segmento_id' => $segmento->id,
        'usuario_id' => $cliente->id,
    ]);
});

it('lists the roster paginated', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $segmento->clientes()->attach([createCliente()->id, createCliente()->id]);

    $this->getJson("/api/segmentos/{$segmento->id}/clientes?offset=0&limit=10")
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 2)
        ->assertJsonCount(2, 'records');
});

// ---------------------------------------------------------------------------
// Produto <-> Segmento (dois lados, mesmo pivot)
// ---------------------------------------------------------------------------

it('attaches a produto from the segmento side', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $produto = createCatalogProduto('Adesivo Exclusivo');

    $this->postJson("/api/segmentos/{$segmento->id}/produtos", ['produto_id' => $produto->id])
        ->assertOk();

    $this->assertDatabaseHas('produto_segmento', [
        'segmento_id' => $segmento->id,
        'produto_id' => $produto->id,
    ]);
});

it('detaches a produto from the segmento side', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $produto = createCatalogProduto('Adesivo Exclusivo');
    $segmento->produtos()->attach($produto->id);

    $this->deleteJson("/api/segmentos/{$segmento->id}/produtos/{$produto->id}")->assertOk();

    $this->assertDatabaseMissing('produto_segmento', [
        'segmento_id' => $segmento->id,
        'produto_id' => $produto->id,
    ]);
});

it('syncs the produto segmento set from the produto side', function () {
    actingAsAdmin();

    $produto = createCatalogProduto('Adesivo Exclusivo');
    $a = createSegmento(['nome' => 'A']);
    $b = createSegmento(['nome' => 'B']);
    $c = createSegmento(['nome' => 'C']);
    $produto->Segmentos()->attach([$a->id, $b->id]);

    $this->putJson("/api/produtos/{$produto->id}/segmentos", ['segmento_ids' => [$b->id, $c->id]])
        ->assertOk();

    $this->assertDatabaseMissing('produto_segmento', ['produto_id' => $produto->id, 'segmento_id' => $a->id]);
    $this->assertDatabaseHas('produto_segmento', ['produto_id' => $produto->id, 'segmento_id' => $b->id]);
    $this->assertDatabaseHas('produto_segmento', ['produto_id' => $produto->id, 'segmento_id' => $c->id]);
    expect($produto->Segmentos()->count())->toBe(2);
});

it('makes a produto aberto when syncing with an empty list', function () {
    actingAsAdmin();

    $produto = createCatalogProduto('Adesivo Exclusivo');
    $produto->Segmentos()->attach(createSegmento()->id);

    $this->putJson("/api/produtos/{$produto->id}/segmentos", ['segmento_ids' => []])
        ->assertOk();

    expect($produto->Segmentos()->count())->toBe(0);
});

it('rejects a cliente token when syncing produto segmentos with 403', function () {
    actingAsCliente();

    $produto = createCatalogProduto('Adesivo Exclusivo');

    $this->putJson("/api/produtos/{$produto->id}/segmentos", ['segmento_ids' => []])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Gap pré-existente (regressão): writes de produto agora são admin-only
// ---------------------------------------------------------------------------

it('rejects a cliente token on produto update with 403', function () {
    actingAsCliente();

    $produto = createCatalogProduto('Adesivo');

    $this->putJson("/api/produtos/{$produto->id}", ['title' => 'Hack'])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
// Categoria exclusiva do Segmento (#181)
// ---------------------------------------------------------------------------

it('torna a categoria exclusiva: vincula a categoria e todos os produtos dela, sem duplicar', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $a = makeCatalogProduct(['title' => 'Adesivo A']);
    $b = Produto::create(['title' => 'Adesivo B', 'status_id' => 1, 'categoria_id' => $a['categoria']->id]);
    $outro = makeCatalogProduct(['title' => 'Capa']);
    $segmento->produtos()->attach($a['produto']->id);

    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $a['categoria']->id])
        ->assertOk()
        ->assertJsonPath('vinculados', 1)
        ->assertJsonPath('total', 2);

    expect($segmento->produtos()->pluck('produtos.id')->sort()->values()->all())
        ->toBe([$a['produto']->id, $b->id])
        ->not->toContain($outro['produto']->id);

    $this->getJson("/api/segmentos/{$segmento->id}/categorias")
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $a['categoria']->id)
        ->assertJsonPath('0.produtos_count', 2);
});

it('produto cadastrado depois numa categoria exclusiva já nasce no segmento, e o form não o tira', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $base = makeCatalogProduct();
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $base['categoria']->id])->assertOk();

    $this->postJson('/api/produtos', [
        'title' => 'Adesivo Novo',
        'description' => null,
        'status_id' => 1,
        'categoria_id' => $base['categoria']->id,
        'fotos' => [['id' => createFoto()->id]],
        'quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => '10,00']],
    ])->assertOk();

    $novo = Produto::where('title', 'Adesivo Novo')->firstOrFail();
    expect($segmento->produtos()->pluck('produtos.id')->all())->toContain($novo->id);

    // O multi-select de segmentos do form de produto manda lista vazia: a categoria manda.
    $this->putJson("/api/produtos/{$novo->id}/segmentos", ['segmento_ids' => []])->assertOk();
    expect($segmento->produtos()->pluck('produtos.id')->all())->toContain($novo->id);
});

it('desvincular a categoria tira os produtos dela do segmento e mantém os demais', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $a = makeCatalogProduct(['title' => 'Adesivo A']);
    $avulso = makeCatalogProduct(['title' => 'Capa avulsa']);
    $segmento->produtos()->attach($avulso['produto']->id);
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $a['categoria']->id])->assertOk();

    $this->deleteJson("/api/segmentos/{$segmento->id}/categorias/{$a['categoria']->id}")->assertOk();

    expect($segmento->produtos()->pluck('produtos.id')->all())->toBe([$avulso['produto']->id]);
    $this->getJson("/api/segmentos/{$segmento->id}/categorias")->assertJsonCount(0);
});

it('valida a categoria e exige admin no vínculo de categoria', function () {
    $segmento = createSegmento();

    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => 1])->assertUnauthorized();

    actingAsCliente();
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => 1])->assertForbidden();

    actingAsAdmin();
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => 99999])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['categoria_id']);
    $this->postJson('/api/segmentos/99999/categorias', ['categoria_id' => 1])->assertNotFound();
});

it('não desvincula pelo lado do segmento o produto herdado da categoria: 409 e o produto segue fechado (#115)', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $a = makeCatalogProduct(['title' => 'Adesivo A']);
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $a['categoria']->id])->assertOk();

    $this->deleteJson("/api/segmentos/{$segmento->id}/produtos/{$a['produto']->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', "O vínculo vem da categoria {$a['categoria']->title}; desvincule pela categoria.");

    expect($segmento->produtos()->wherePivot('origem', 'categoria')->pluck('produtos.id')->all())->toBe([$a['produto']->id]);
});

it('o form de produto só sincroniza vínculos manuais e não converte o herdado em manual (#115)', function () {
    actingAsAdmin();

    $herdado = createSegmento(['nome' => 'Herdado']);
    $manual = createSegmento(['nome' => 'Manual']);
    $a = makeCatalogProduct(['title' => 'Adesivo A']);
    $this->postJson("/api/segmentos/{$herdado->id}/categorias", ['categoria_id' => $a['categoria']->id])->assertOk();
    $this->putJson("/api/produtos/{$a['produto']->id}/segmentos", ['segmento_ids' => [$herdado->id, $manual->id]])->assertOk();

    $origens = fn () => \Illuminate\Support\Facades\DB::table('produto_segmento')->where('produto_id', $a['produto']->id)
        ->orderBy('segmento_id')->pluck('origem', 'segmento_id')->all();
    expect($origens())->toBe([$herdado->id => 'categoria', $manual->id => 'manual']);

    $this->putJson("/api/produtos/{$a['produto']->id}/segmentos", ['segmento_ids' => []])->assertOk();
    expect($origens())->toBe([$herdado->id => 'categoria']);

    // Liberar a categoria abre o produto: o herdado não virou manual no caminho.
    $this->deleteJson("/api/segmentos/{$herdado->id}/categorias/{$a['categoria']->id}")->assertOk();
    expect($origens())->toBe([]);
});

it('returns 409 when deleting a segmento with a categoria exclusiva (#115)', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $vazia = createTipo('categoria-vazia');
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $vazia->id])->assertOk();

    $this->deleteJson("/api/segmentos/{$segmento->id}")->assertStatus(409);
    expect(Segmento::find($segmento->id))->not->toBeNull();
});

it('expõe a origem do vínculo e a categoria do herdado, na aba do segmento e no form do produto (#115)', function () {
    actingAsAdmin();

    $segmento = createSegmento();
    $a = makeCatalogProduct(['title' => 'Adesivo A']);
    $avulso = makeCatalogProduct(['title' => 'Capa avulsa']);
    $segmento->produtos()->attach($avulso['produto']->id);
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $a['categoria']->id])->assertOk();

    $records = collect($this->getJson("/api/segmentos/{$segmento->id}/produtos")->assertOk()->json('records'))->keyBy('id');
    expect($records[$a['produto']->id])->toMatchArray(['origem' => 'categoria', 'via_categoria' => $a['categoria']->title])
        ->and($records[$avulso['produto']->id])->toMatchArray(['origem' => 'manual', 'via_categoria' => null]);

    $this->getJson("/api/produtos/cadastros/{$a['produto']->id}")->assertOk()
        ->assertJsonPath('segmentos.0.origem', 'categoria')
        ->assertJsonPath('segmentos.0.via_categoria', $a['categoria']->title);
});
