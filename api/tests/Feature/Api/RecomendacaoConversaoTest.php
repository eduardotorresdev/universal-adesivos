<?php

use App\Models\Carrinho;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\RecomendacaoEvento;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// Add-to-cart (logado)
// ---------------------------------------------------------------------------

it('add to cart de produto servido grava conversao para logado', function () {
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $catalog = makeCatalogProduct(['title' => 'Servido']);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);

    addItemAoCarrinho($produto, $quantidade, 1);

    $this->assertDatabaseHas('recomendacao_eventos', [
        'tipo' => 'conversao',
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'usuario_id' => $cliente->id,
        'carrinho_id' => $carrinho->id,
    ]);
});

it('add to cart sem servida recente nao grava conversao', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    addItemAoCarrinho($produto, $quantidade, 1);

    $this->assertDatabaseCount('recomendacao_eventos', 0);
});

it('add to cart nao duplica conversao do mesmo par na janela', function () {
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $catalog = makeCatalogProduct(['title' => 'Servido']);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);

    addItemAoCarrinho($produto, $quantidade, 1);
    addItemAoCarrinho($produto, $quantidade, 2);

    expect(RecomendacaoEvento::where('tipo', 'conversao')->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// Checkout
// ---------------------------------------------------------------------------

it('checkout reconcilia recomendacao_id no pedido produto', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $catalog = makeCatalogProduct(['title' => 'Servido']);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade)],
    ])->assertOk();

    $pedidoProduto = PedidoProduto::query()->where('original_id', $produto->id)->first();
    expect($pedidoProduto->recomendacao_id)->toBe($regra->id);

    $this->assertDatabaseHas('recomendacao_eventos', [
        'tipo' => 'conversao',
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);
});

it('checkout com produto duplicado atribui recomendacao_id em todas as linhas mas grava uma unica conversao', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $catalog = makeCatalogProduct(['title' => 'Servido']);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($produto, $quantidade, ['quantidade' => 1]),
            cartPayload($produto, $quantidade, ['quantidade' => 2]),
        ],
    ])->assertOk();

    $linhas = PedidoProduto::query()->where('original_id', $produto->id)->get();
    expect($linhas)->toHaveCount(2)
        ->and($linhas->pluck('recomendacao_id')->unique()->all())->toBe([$regra->id]);

    $this->assertDatabaseCount('recomendacao_eventos', 2); // 1 servida (seedada) + 1 conversao (não duplicada)
});

it('checkout convidado reconcilia por device_id', function () {
    Mail::fake();
    createAdminRecipient();

    $catalog = makeCatalogProduct(['title' => 'Servido']);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'device_id' => 'guest-device-checkout',
    ]);

    $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '(85) 99999-9999',
        'device_id' => 'guest-device-checkout',
        'produtos' => [cartPayload($produto, $quantidade)],
    ])->assertOk();

    $pedidoProduto = PedidoProduto::query()->where('original_id', $produto->id)->first();
    expect($pedidoProduto->recomendacao_id)->toBe($regra->id);

    $this->assertDatabaseHas('recomendacao_eventos', [
        'tipo' => 'conversao',
        'recomendacao_id' => $regra->id,
        'usuario_id' => null,
        'device_id' => 'guest-device-checkout',
    ]);
});

it('checkout sem servida deixa recomendacao_id nulo', function () {
    Mail::fake();
    createAdminRecipient();

    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [cartPayload($produto, $quantidade)],
    ])->assertOk();

    $pedidoProduto = PedidoProduto::query()->where('original_id', $produto->id)->first();
    expect($pedidoProduto->recomendacao_id)->toBeNull();
    $this->assertDatabaseCount('recomendacao_eventos', 0);
});

// ---------------------------------------------------------------------------
// Invariantes de domínio
// ---------------------------------------------------------------------------

it('recomendacao_id no pedido nao altera subtotal nem total', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 50.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::first();
    expect((float) $pedido->subtotal)->toBe(150.0)
        ->and((float) $pedido->total)->toBe(150.0);

    $pedidoProduto = PedidoProduto::first();
    expect($pedidoProduto->recomendacao_id)->toBe($regra->id);
});

it('linha recomendada entra no total ao contrario do brinde', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $regra = createRecomendacao(['produto_recomendado_id' => $produto->id]);
    seedRecomendacaoEvento('servida', [
        'recomendacao_id' => $regra->id,
        'produto_recomendado_id' => $produto->id,
        'carrinho_id' => $carrinho->id,
    ]);

    $brindeProduto = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    createBrinde(['condicao_valor' => 50, 'brinde_produto_id' => $brindeProduto->id]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 1])],
    ])->assertOk();

    $pedido = Pedido::first();
    $linhaRecomendada = $pedido->Produtos()->where('brinde', false)->first();
    $linhaBrinde = $pedido->Produtos()->where('brinde', true)->first();

    expect($linhaRecomendada->recomendacao_id)->toBe($regra->id)
        ->and($linhaBrinde)->not->toBeNull()
        ->and((float) $pedido->total)->toBe(100.0);
});
