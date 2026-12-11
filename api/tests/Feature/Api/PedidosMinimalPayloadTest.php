<?php

use App\Models\PedidoProduto;
use Illuminate\Support\Facades\Mail;

it('pedido_created_from_minimal_payload_without_title_or_categoria', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $response = $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [[
            'id' => $produto->id,
            'quantidade' => 2,
            'quantidade_produto' => ['id' => $quantidade->id],
        ]],
    ]);

    $response->assertOk()->assertJsonStructure(['id']);

    $pedidoProduto = PedidoProduto::query()->first();
    expect($pedidoProduto->title)->toBe($produto->title)
        ->and($pedidoProduto->categoria_id)->toBe($produto->categoria_id)
        ->and($pedidoProduto->quantidade)->toBe(2);
});

it('pedido_line_snapshots_photo_derived_from_produto', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['foto' => true]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [[
            'id' => $produto->id,
            'quantidade' => 1,
            'quantidade_produto' => ['id' => $quantidade->id],
        ]],
    ])->assertOk();

    $pedidoProduto = PedidoProduto::query()->first();

    $this->assertDatabaseHas('fotos', [
        'foto_id' => $pedidoProduto->id,
        'foto_type' => PedidoProduto::class,
        'path' => 'produtos/teste.jpg',
        'thumb_path' => 'produtos/teste-thumb.jpg',
    ]);
});

it('pedido_linha_sem_foto_no_produto_nao_cria_registro_de_foto', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [[
            'id' => $produto->id,
            'quantidade' => 1,
            'quantidade_produto' => ['id' => $quantidade->id],
        ]],
    ])->assertOk();

    $this->assertDatabaseCount('fotos', 0);
});
