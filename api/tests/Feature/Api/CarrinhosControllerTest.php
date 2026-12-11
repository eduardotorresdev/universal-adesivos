<?php

use App\Models\Carrinho;
use App\Models\CarrinhoItem;

function addItemViaApi($test, $produto, $embalagem, int $quantidade = 1): void
{
    $test->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => $quantidade,
    ])->assertOk();
}

it('exige sessão no GET e no sync', function () {
    $this->getJson('/api/carrinhos')->assertUnauthorized();
    $this->postJson('/api/carrinhos/sincronizacoes')->assertUnauthorized();
});

it('cria um carrinho aberto vazio quando não existe', function () {
    $cliente = actingAsCliente();

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonPath('status', 'aberto')
        ->assertJsonCount(0, 'itens')
        ->assertJsonPath('tem_alteracoes', false)
        ->assertJsonStructure(['id', 'status', 'updated_at', 'itens', 'totais', 'tem_alteracoes']);

    expect(Carrinho::where('usuario_id', $cliente->id)->where('status', 'aberto')->count())->toBe(1);
});

it('mantém um único carrinho aberto por Cliente', function () {
    $cliente = actingAsCliente();

    $this->getJson('/api/carrinhos')->assertOk();
    $this->getJson('/api/carrinhos')->assertOk();

    expect(Carrinho::where('usuario_id', $cliente->id)->where('status', 'aberto')->count())->toBe(1);
});

it('serializa Produto completo + embalagem + quantidade + totais', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    $produto = $catalogo['produto'];
    $embalagem = $catalogo['quantidades']->first();

    addItemViaApi($this, $produto, $embalagem, 3);

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonStructure([
            'itens' => [['produto' => ['id', 'title', 'fotos', 'quantidades'], 'quantidade', 'embalagem' => ['id', 'price', 'label'], 'alteracao']],
            'totais' => ['itens_count', 'quantidade_total', 'subtotal'],
        ])
        ->assertJsonPath('totais.quantidade_total', 3)
        ->assertJsonPath('totais.subtotal', round($embalagem->price * 3, 2));
});

it('isola o carrinho por Cliente — um não vê nem afeta o do outro', function () {
    $catalogo = makeCatalogProduct();
    $produto = $catalogo['produto'];
    $embalagem = $catalogo['quantidades']->first();

    $clienteA = actingAsCliente();
    addItemViaApi($this, $produto, $embalagem, 5);

    $clienteB = actingAsCliente();
    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonCount(0, 'itens');

    // B não consegue mexer na linha de A
    $this->deleteJson("/api/carrinhos/itens/{$produto->id}")
        ->assertOk()
        ->assertJsonCount(0, 'itens');

    // A continua com o item
    actingAsCliente($clienteA);
    $this->getJson('/api/carrinhos')->assertOk()->assertJsonCount(1, 'itens');
});

it('sync com array vazio é no-op', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    addItemViaApi($this, $catalogo['produto'], $catalogo['quantidades']->first(), 2);

    $this->postJson('/api/carrinhos/sincronizacoes', ['itens' => []])
        ->assertOk()
        ->assertJsonCount(1, 'itens');
});

it('sync mescla: novo entra, existente é sobrescrito pelo payload', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct([
        'quantidades' => [
            ['prev_price' => null, 'price' => 10.0, 'quantidade' => 5],
            ['prev_price' => null, 'price' => 20.0, 'quantidade' => 10],
        ],
    ]);
    $produtoExistente = $catalogo['produto'];
    $embA = $catalogo['quantidades']->get(0);
    $embB = $catalogo['quantidades']->get(1);

    $novo = makeCatalogProduct();

    addItemViaApi($this, $produtoExistente, $embA, 2);

    $this->postJson('/api/carrinhos/sincronizacoes', [
        'itens' => [
            ['produto_id' => $produtoExistente->id, 'quantidade_produto_id' => $embB->id, 'quantidade' => 9],
            ['produto_id' => $novo['produto']->id, 'quantidade_produto_id' => $novo['quantidades']->first()->id, 'quantidade' => 1],
        ],
    ])->assertOk()->assertJsonCount(2, 'itens');

    $linha = CarrinhoItem::where('produto_id', $produtoExistente->id)->first();
    expect($linha->quantidade)->toBe(9);
    expect($linha->quantidade_produto_id)->toBe($embB->id);
});

it('sync ignora produto inexistente e morto sem quebrar', function () {
    actingAsCliente();
    $vivo = makeCatalogProduct();
    $morto = makeCatalogProduct(['status_id' => 2]);

    $this->postJson('/api/carrinhos/sincronizacoes', [
        'itens' => [
            ['produto_id' => $vivo['produto']->id, 'quantidade_produto_id' => $vivo['quantidades']->first()->id, 'quantidade' => 1],
            ['produto_id' => $morto['produto']->id, 'quantidade_produto_id' => $morto['quantidades']->first()->id, 'quantidade' => 1],
            ['produto_id' => 999999, 'quantidade_produto_id' => 888888, 'quantidade' => 1],
        ],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'itens')
        ->assertJsonPath('itens.0.produto.id', $vivo['produto']->id);
});
