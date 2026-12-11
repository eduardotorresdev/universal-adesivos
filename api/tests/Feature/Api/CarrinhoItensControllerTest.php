<?php

use App\Models\Carrinho;
use App\Models\CarrinhoItem;

it('exige sessão em todas as rotas de itens', function () {
    $this->postJson('/api/carrinhos/itens')->assertUnauthorized();
    $this->patchJson('/api/carrinhos/itens/1')->assertUnauthorized();
    $this->deleteJson('/api/carrinhos/itens/1')->assertUnauthorized();
    $this->deleteJson('/api/carrinhos/itens')->assertUnauthorized();
});

it('adiciona um item e devolve o carrinho serializado', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    $produto = $catalogo['produto'];
    $embalagem = $catalogo['quantidades']->first();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => 3,
    ])
        ->assertOk()
        ->assertJsonPath('itens.0.produto.id', $produto->id)
        ->assertJsonPath('itens.0.embalagem.id', $embalagem->id)
        ->assertJsonPath('itens.0.quantidade', 3)
        ->assertJsonPath('itens.0.alteracao', null)
        ->assertJsonPath('totais.itens_count', 1);

    expect(CarrinhoItem::count())->toBe(1);
});

it('faz upsert por produto sem duplicar a linha (troca embalagem/qtd sobrescreve)', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct([
        'quantidades' => [
            ['prev_price' => null, 'price' => 10.0, 'quantidade' => 5],
            ['prev_price' => null, 'price' => 20.0, 'quantidade' => 10],
        ],
    ]);
    $produto = $catalogo['produto'];
    $embA = $catalogo['quantidades']->get(0);
    $embB = $catalogo['quantidades']->get(1);

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embA->id,
        'quantidade' => 2,
    ])->assertOk();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embB->id,
        'quantidade' => 7,
    ])
        ->assertOk()
        ->assertJsonCount(1, 'itens')
        ->assertJsonPath('itens.0.embalagem.id', $embB->id)
        ->assertJsonPath('itens.0.quantidade', 7);

    expect(CarrinhoItem::count())->toBe(1);
});

it('recusa embalagem que não pertence ao produto', function () {
    actingAsCliente();
    $produto = makeCatalogProduct()['produto'];
    $outro = makeCatalogProduct();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $outro['quantidades']->first()->id,
        'quantidade' => 1,
    ])->assertStatus(422);
});

it('troca a embalagem e a quantidade via PATCH pelo produto_id', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct([
        'quantidades' => [
            ['prev_price' => null, 'price' => 10.0, 'quantidade' => 5],
            ['prev_price' => null, 'price' => 20.0, 'quantidade' => 10],
        ],
    ]);
    $produto = $catalogo['produto'];
    $embA = $catalogo['quantidades']->get(0);
    $embB = $catalogo['quantidades']->get(1);

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embA->id,
        'quantidade' => 2,
    ])->assertOk();

    $this->patchJson("/api/carrinhos/itens/{$produto->id}", [
        'quantidade' => 9,
        'quantidade_produto_id' => $embB->id,
    ])
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 9)
        ->assertJsonPath('itens.0.embalagem.id', $embB->id);
});

it('PATCH em linha inexistente devolve 404', function () {
    actingAsCliente();
    $this->patchJson('/api/carrinhos/itens/999999', ['quantidade' => 2])->assertNotFound();
});

it('remove a linha e é idempotente', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    $produto = $catalogo['produto'];

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
        'quantidade' => 1,
    ])->assertOk();

    $this->deleteJson("/api/carrinhos/itens/{$produto->id}")
        ->assertOk()
        ->assertJsonCount(0, 'itens');

    // idempotente: remover de novo não quebra
    $this->deleteJson("/api/carrinhos/itens/{$produto->id}")
        ->assertOk()
        ->assertJsonCount(0, 'itens');

    expect(CarrinhoItem::count())->toBe(0);
});

it('limpa o carrinho mantendo-o aberto', function () {
    $cliente = actingAsCliente();
    $catalogo = makeCatalogProduct();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $catalogo['produto']->id,
        'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
        'quantidade' => 4,
    ])->assertOk();

    $this->deleteJson('/api/carrinhos/itens')
        ->assertOk()
        ->assertJsonCount(0, 'itens')
        ->assertJsonPath('status', 'aberto');

    expect(CarrinhoItem::count())->toBe(0);
    expect(Carrinho::where('usuario_id', $cliente->id)->where('status', 'aberto')->count())->toBe(1);
});
