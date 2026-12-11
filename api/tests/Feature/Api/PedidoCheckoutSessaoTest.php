<?php

use App\Models\Carrinho;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// A. Convidado preservado (sem regressão)
// ---------------------------------------------------------------------------

it('guest checkout without nome or telefone is rejected', function () {
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertStatus(422)->assertJsonValidationErrors(['nome', 'telefone']);

    $this->assertDatabaseCount('pedidos', 0);
});

// ---------------------------------------------------------------------------
// B. Amarra no token / spoof impossível
// ---------------------------------------------------------------------------

it('authenticated checkout binds usuario_id to the session and nulls guest fields', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteA = actingAsCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    $pedido = Pedido::query()->first();
    expect($pedido->usuario_id)->toBe($clienteA->id)
        ->and($pedido->nome)->toBeNull()
        ->and($pedido->telefone)->toBeNull();
});

it('authenticated checkout ignores a forged usuario_id in the body', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteA = actingAsCliente();
    $clienteB = createCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'usuario_id' => $clienteB->id,
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    $pedido = Pedido::query()->first();
    expect($pedido->usuario_id)->toBe($clienteA->id);
});

it('guest checkout ignores a forged usuario_id and links to a fresh Contato, never the forged Cliente', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteB = createCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'usuario_id' => $clienteB->id,
        'nome' => 'Convidado',
        'telefone' => '(85) 99999-0000',
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    // O convidado é materializado como Contato (tipo 3, ADR 0016); o pedido liga
    // nele — nunca no Cliente forjado do corpo.
    $contato = Usuario::where('tipo_id', Usuario::TIPO_CONTATO)->first();
    $pedido = Pedido::query()->first();

    expect($pedido->usuario_id)->not->toBe($clienteB->id)
        ->and($contato)->not->toBeNull()
        ->and($pedido->usuario_id)->toBe($contato->id)
        ->and($pedido->nome)->toBe('Convidado');
});

it('guest checkout with forged usuario_id but no guest fields is rejected', function () {
    $clienteB = createCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'usuario_id' => $clienteB->id,
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertStatus(422)->assertJsonValidationErrors(['nome', 'telefone']);

    $this->assertDatabaseCount('pedidos', 0);
});

// ---------------------------------------------------------------------------
// C. Conversão do carrinho
// ---------------------------------------------------------------------------

it('authenticated checkout converts the open cart and links convertido_pedido_id', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteA = actingAsCliente();
    Carrinho::create(['usuario_id' => $clienteA->id, 'status' => 'aberto']);
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    $pedido = Pedido::query()->first();
    $carrinho = Carrinho::where('usuario_id', $clienteA->id)->first();

    expect($carrinho->status)->toBe('convertido')
        ->and($carrinho->convertido_pedido_id)->toBe($pedido->id);

    $this->assertDatabaseCount('carrinhos', 1);
    expect(Carrinho::where('usuario_id', $clienteA->id)->where('status', 'aberto')->count())->toBe(0);
});

it('authenticated checkout with no open cart still creates the order', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    $this->assertDatabaseCount('pedidos', 1);
    $this->assertDatabaseCount('carrinhos', 0);
});

it('guest checkout never touches or creates a cart', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'nome' => 'Convidado',
        'telefone' => '(85) 00000-0000',
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    $this->assertDatabaseCount('carrinhos', 0);
});

it('checkout converts only the buyers own open cart', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteA = actingAsCliente();
    $clienteB = createCliente();
    Carrinho::create(['usuario_id' => $clienteA->id, 'status' => 'aberto']);
    Carrinho::create(['usuario_id' => $clienteB->id, 'status' => 'aberto']);
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    expect(Carrinho::where('usuario_id', $clienteA->id)->value('status'))->toBe('convertido');
    expect(Carrinho::where('usuario_id', $clienteB->id)->value('status'))->toBe('aberto');
});

// ---------------------------------------------------------------------------
// D. Atomicidade / preservação
// ---------------------------------------------------------------------------

it('stale package on authenticated checkout returns 422 and leaves the cart open with no order', function () {
    Mail::fake();
    createAdminRecipient();
    $clienteA = actingAsCliente();
    Carrinho::create(['usuario_id' => $clienteA->id, 'status' => 'aberto']);
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first(), [
                'quantidade_produto' => ['id' => 777777],
            ]),
        ],
    ])->assertStatus(422)->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE');

    $this->assertDatabaseCount('pedidos', 0);

    $carrinho = Carrinho::where('usuario_id', $clienteA->id)->first();
    expect($carrinho->status)->toBe('aberto')
        ->and($carrinho->convertido_pedido_id)->toBeNull();
});
