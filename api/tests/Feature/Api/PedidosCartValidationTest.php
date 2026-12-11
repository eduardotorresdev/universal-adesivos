<?php

use App\Mail\PedidoCriado;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use Illuminate\Support\Facades\Mail;

it('validates a current cart as ok', function () {
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($produto, $quantidade)],
    ])
        ->assertOk()
        ->assertJson([
            'code' => 'CART_VALIDATION_OK',
            'items' => [],
        ]);
});

it('returns stale package details with a resolved quantity', function () {
    $catalog = makeCatalogProduct([
        'quantidades' => [
            ['prev_price' => null, 'price' => 10.0, 'quantidade' => 5],
            ['prev_price' => 25.0, 'price' => 20.0, 'quantidade' => 10],
        ],
    ]);
    $produto = $catalog['produto'];
    $currentQuantidade = $catalog['quantidades']->first();

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [
            cartPayload($produto, $currentQuantidade, [
                'quantidade_produto' => ['id' => 999999],
            ]),
        ],
    ])
        ->assertOk()
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonPath('items.0.index', 0)
        ->assertJsonPath('items.0.produto_id', $produto->id)
        ->assertJsonPath('items.0.title', $produto->title)
        ->assertJsonPath('items.0.stale_quantidade_id', 999999)
        ->assertJsonPath('items.0.resolved_quantidade.id', $currentQuantidade->id)
        ->assertJsonPath('items.0.resolved_quantidade.label', '5 unidades')
        ->assertJsonCount(2, 'items.0.available_quantidades');
});

it('marks inactive and missing products as stale without resolved quantities', function () {
    $inactive = makeCatalogProduct(['status_id' => 2]);
    $inactiveProduto = $inactive['produto'];
    $inactiveQuantidade = $inactive['quantidades']->first();

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [
            cartPayload($inactiveProduto, $inactiveQuantidade),
            [
                'id' => 123456,
                'title' => 'Produto removido',
                'quantidade' => 1,
                'quantidade_produto' => ['id' => 654321],
            ],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonPath('items.0.index', 0)
        ->assertJsonPath('items.0.title', $inactiveProduto->title)
        ->assertJsonPath('items.0.resolved_quantidade', null)
        ->assertJsonPath('items.0.available_quantidades', [])
        ->assertJsonPath('items.1.index', 1)
        ->assertJsonPath('items.1.produto_id', 123456)
        ->assertJsonPath('items.1.title', 'Produto removido')
        ->assertJsonPath('items.1.resolved_quantidade', null)
        ->assertJsonPath('items.1.available_quantidades', []);
});

it('marks an active product without packages as stale', function () {
    $catalog = makeCatalogProduct(['quantidades' => []]);
    $produto = $catalog['produto'];

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [[
            'id' => $produto->id,
            'title' => $produto->title,
            'quantidade' => 1,
            'quantidade_produto' => ['id' => 10],
        ]],
    ])
        ->assertOk()
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonPath('items.0.produto_id', $produto->id)
        ->assertJsonPath('items.0.resolved_quantidade', null)
        ->assertJsonPath('items.0.available_quantidades', []);
});

it('preserves indexes when valid and stale items are mixed', function () {
    $valid = makeCatalogProduct(['title' => 'Produto valido']);
    $stale = makeCatalogProduct(['title' => 'Produto stale']);

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [
            cartPayload($valid['produto'], $valid['quantidades']->first()),
            cartPayload($stale['produto'], $stale['quantidades']->first(), [
                'quantidade_produto' => ['id' => 8888],
            ]),
        ],
    ])
        ->assertOk()
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.index', 1);
});

it('still rejects an empty cart validation payload', function () {
    $this->postJson('/api/carrinhos/validacoes', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['produtos']);

    $this->postJson('/api/carrinhos/validacoes', ['produtos' => []])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['produtos']);
});

it('heals malformed cart items instead of rejecting the whole cart', function () {
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    // Item válido (índice 0) + item corrompido sem id e com quantidade inválida (índice 1).
    // Antes isso devolvia 422 e travava o checkout inteiro; agora o item bom é
    // preservado e só o corrompido é sinalizado como removível.
    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [
            cartPayload($produto, $quantidade),
            ['quantidade' => 0, 'quantidade_produto' => []],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.index', 1)
        ->assertJsonPath('items.0.produto_id', null)
        ->assertJsonPath('items.0.resolved_quantidade', null)
        ->assertJsonPath('items.0.available_quantidades', []);
});

it('creates a guest order with product, photo, quantity snapshot, session, and email', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['foto' => true]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    $foto = $catalog['foto'];

    $response = $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [
            cartPayload($produto, $quantidade, [
                'foto' => ['id' => $foto->id],
                'quantidade' => 3,
            ]),
        ],
    ])->assertOk();

    $pedido = Pedido::query()->first();
    expect($response->json('id'))->toBe($pedido->id);
    expect($pedido)->not->toBeNull()
        ->and($pedido->nome)->toBe('Cliente Teste')
        ->and($pedido->telefone)->toBe('(85) 99999-9999')
        ->and($pedido->status->value)->toBe('confirmado');

    $pedidoProduto = PedidoProduto::query()->first();
    expect($pedidoProduto->original_id)->toBe($produto->id)
        ->and($pedidoProduto->title)->toBe($produto->title)
        ->and($pedidoProduto->categoria_id)->toBe($produto->categoria_id)
        ->and($pedidoProduto->quantidade)->toBe(3);

    $this->assertDatabaseHas('fotos', [
        'foto_id' => $pedidoProduto->id,
        'foto_type' => PedidoProduto::class,
        'hash' => 'hash-teste',
        'path' => 'produtos/teste.jpg',
        'thumb_path' => 'produtos/teste-thumb.jpg',
    ]);

    $this->assertDatabaseHas('quantidade_produtos', [
        'produto_id' => $pedidoProduto->id,
        'produto_type' => PedidoProduto::class,
        'price' => $quantidade->price,
        'quantidade' => $quantidade->quantidade,
        'quantidade_tipo_id' => $quantidade->quantidade_tipo_id,
    ]);

    $this->assertSame($pedido->id, session('pedidoId'));
    Mail::assertSent(PedidoCriado::class);
});

it('creates an authenticated user order without guest fields', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first()),
        ],
    ])->assertOk();

    $pedido = Pedido::query()->first();
    expect($pedido->usuario_id)->toBe($cliente->id)
        ->and($pedido->nome)->toBeNull()
        ->and($pedido->telefone)->toBeNull();
});

it('trusts product fields from the database instead of spoofed payload fields', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['title' => 'Titulo real']);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [
            cartPayload($produto, $quantidade, [
                'title' => 'Titulo fraudado',
                'categoria_id' => 99999,
            ]),
        ],
    ])->assertOk();

    $pedidoProduto = PedidoProduto::query()->first();
    expect($pedidoProduto->title)->toBe('Titulo real')
        ->and($pedidoProduto->categoria_id)->toBe($produto->categoria_id);
});

it('creates multiple valid products independently', function () {
    Mail::fake();
    createAdminRecipient();
    $first = makeCatalogProduct(['title' => 'Primeiro']);
    $second = makeCatalogProduct(['title' => 'Segundo']);

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [
            cartPayload($first['produto'], $first['quantidades']->first(), ['quantidade' => 1]),
            cartPayload($second['produto'], $second['quantidades']->first(), ['quantidade' => 4]),
        ],
    ])->assertOk();

    $this->assertDatabaseCount('pedidos', 1);
    $this->assertDatabaseCount('pedido_produtos', 2);
    $this->assertDatabaseHas('pedido_produtos', ['title' => 'Primeiro', 'quantidade' => 1]);
    $this->assertDatabaseHas('pedido_produtos', ['title' => 'Segundo', 'quantidade' => 4]);
});

it('rejects stale packages during order creation without creating records', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first(), [
                'quantidade_produto' => ['id' => 777777],
            ]),
        ],
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE');

    $this->assertDatabaseCount('pedidos', 0);
    $this->assertDatabaseCount('pedido_produtos', 0);
    Mail::assertNothingSent();
});

it('rejects inactive and missing products during order creation without creating records', function () {
    Mail::fake();
    createAdminRecipient();
    $inactive = makeCatalogProduct(['status_id' => 2]);

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [
            cartPayload($inactive['produto'], $inactive['quantidades']->first()),
        ],
    ])->assertStatus(422);

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [[
            'id' => 555555,
            'title' => 'Ausente',
            'categoria_id' => 1,
            'quantidade' => 1,
            'foto' => null,
            'quantidade_produto' => ['id' => 444444],
        ]],
    ])->assertStatus(422);

    $this->assertDatabaseCount('pedidos', 0);
    $this->assertDatabaseCount('pedido_produtos', 0);
    Mail::assertNothingSent();
});

it('rejects empty carts before creating an order', function () {
    seedOrderStatuses();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [],
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['produtos']);

    $this->assertDatabaseCount('pedidos', 0);
});

it('rejects an order where a product quantity is zero', function () {
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [
            cartPayload($catalog['produto'], $catalog['quantidades']->first(), [
                'quantidade' => 0,
            ]),
        ],
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['produtos.0.quantidade']);

    $this->assertDatabaseCount('pedidos', 0);
});

it('takes the price snapshot from the database, ignoring spoofed prices in the payload', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '123',
        'produtos' => [
            cartPayload($produto, $quantidade, [
                'quantidade_produto' => ['id' => $quantidade->id, 'price' => 9999.99],
            ]),
        ],
    ])->assertOk();

    $this->assertDatabaseHas('quantidade_produtos', [
        'produto_type' => PedidoProduto::class,
        'price' => $quantidade->price,
    ]);
    $this->assertDatabaseMissing('quantidade_produtos', [
        'produto_type' => PedidoProduto::class,
        'price' => 9999.99,
    ]);
});
