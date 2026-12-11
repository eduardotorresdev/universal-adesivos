<?php

use App\Models\Favorito;

it('requires auth on every favoritos route', function () {
    $this->getJson('/api/favoritos')->assertUnauthorized();
    $this->postJson('/api/favoritos', ['produto_id' => 1])->assertUnauthorized();
    $this->deleteJson('/api/favoritos/1')->assertUnauthorized();
    $this->postJson('/api/favoritos/sincronizacoes', ['produto_ids' => []])->assertUnauthorized();
});

it('lists only the cliente favoritos as full products, newest first', function () {
    $cliente = actingAsCliente();
    $a = makeCatalogProduct(['title' => 'Antigo'])['produto'];
    $b = makeCatalogProduct(['title' => 'Novo'])['produto'];

    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $a->id, 'created_at' => now()->subDay()]);
    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $b->id, 'created_at' => now()]);

    $response = $this->getJson('/api/favoritos')
        ->assertOk()
        ->assertJsonPath('data.0.id', $b->id)
        ->assertJsonPath('data.1.id', $a->id);

    // serialização completa do catálogo (Fotos + Quantidades)
    $response->assertJsonStructure(['data' => [['id', 'fotos', 'quantidades', 'categoria']]]);
    expect(count($response->json('data')))->toBe(2);
});

it('omits soft-deleted produtos from the favoritos list', function () {
    $cliente = actingAsCliente();
    $produto = makeCatalogProduct()['produto'];
    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id, 'created_at' => now()]);

    $produto->delete();

    $this->getJson('/api/favoritos')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('adds a favorito idempotently', function () {
    $cliente = actingAsCliente();
    $produto = makeCatalogProduct()['produto'];

    $this->postJson('/api/favoritos', ['produto_id' => $produto->id])->assertCreated();
    $this->postJson('/api/favoritos', ['produto_id' => $produto->id])->assertCreated();

    expect(Favorito::where('usuario_id', $cliente->id)->where('produto_id', $produto->id)->count())->toBe(1);
});

it('removes a favorito by produto_id idempotently', function () {
    $cliente = actingAsCliente();
    $produto = makeCatalogProduct()['produto'];
    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id, 'created_at' => now()]);

    $this->deleteJson("/api/favoritos/{$produto->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // remover de novo (inexistente) não falha
    $this->deleteJson("/api/favoritos/{$produto->id}")->assertOk();

    expect(Favorito::where('usuario_id', $cliente->id)->count())->toBe(0);
});

it('syncs the guest buffer as an idempotent union, ignoring dead/missing ids', function () {
    $cliente = actingAsCliente();
    $a = makeCatalogProduct()['produto'];
    $b = makeCatalogProduct()['produto'];
    $morto = makeCatalogProduct()['produto'];
    $morto->delete();

    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $a->id, 'created_at' => now()]);

    $this->postJson('/api/favoritos/sincronizacoes', [
        'produto_ids' => [$a->id, $b->id, $morto->id, 999999],
    ])->assertOk()->assertJsonCount(2, 'data');

    expect(Favorito::where('usuario_id', $cliente->id)->pluck('produto_id')->sort()->values()->all())
        ->toBe([$a->id, $b->id]);
});

it('treats an empty sync as a no-op', function () {
    $cliente = actingAsCliente();

    $this->postJson('/api/favoritos/sincronizacoes', ['produto_ids' => []])
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect(Favorito::where('usuario_id', $cliente->id)->count())->toBe(0);
});

it('isolates favoritos between clientes', function () {
    $outro = createCliente();
    $produtoOutro = makeCatalogProduct()['produto'];
    Favorito::create(['usuario_id' => $outro->id, 'produto_id' => $produtoOutro->id, 'created_at' => now()]);

    $cliente = actingAsCliente();

    // não vê o favorito do outro
    $this->getJson('/api/favoritos')->assertOk()->assertJsonCount(0, 'data');

    // deletar pelo produto_id do outro não afeta o outro cliente
    $this->deleteJson("/api/favoritos/{$produtoOutro->id}")->assertOk();
    expect(Favorito::where('usuario_id', $outro->id)->count())->toBe(1);
});

it('omits inactive produtos and produtos of inactive or deleted categorias, keeps live ones', function () {
    $cliente = actingAsCliente();
    $vivo = makeCatalogProduct(['title' => 'Vivo'])['produto'];
    $inativo = makeCatalogProduct(['status_id' => 2])['produto'];
    $catInativa = makeCatalogProduct()['produto'];
    $catInativa->Categoria->update(['status_id' => 2]);
    $catApagada = makeCatalogProduct()['produto'];
    $catApagada->Categoria->delete();
    foreach ([$vivo, $inativo, $catInativa, $catApagada] as $p) {
        Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $p->id, 'created_at' => now()]);
    }

    $this->getJson('/api/favoritos')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $vivo->id);
});

it('does not persist dead produtos on sync or store', function () {
    $cliente = actingAsCliente();
    $vivo = makeCatalogProduct()['produto'];
    $inativo = makeCatalogProduct(['status_id' => 2])['produto'];

    $this->postJson('/api/favoritos/sincronizacoes', ['produto_ids' => [$vivo->id, $inativo->id]])
        ->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/api/favoritos', ['produto_id' => $inativo->id])->assertNotFound();

    expect(Favorito::where('usuario_id', $cliente->id)->pluck('produto_id')->all())->toBe([$vivo->id]);
});

it('validacoes devolve resolved_quantidade nula para produto de categoria apagada', function () {
    $catalog = makeCatalogProduct();
    $catalog['produto']->Categoria->delete();

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [['id' => $catalog['produto']->id, 'quantidade_produto' => ['id' => $catalog['quantidades']->first()->id], 'quantidade' => 1]],
    ])->assertOk()->assertJsonPath('items.0.resolved_quantidade', null);
});
