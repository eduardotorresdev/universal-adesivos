<?php

use App\Models\BrindeEvento;
use App\Models\BrindeResgate;
use App\Models\Pedido;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// Derive logado (GET /carrinhos) → disparo/servida
// ---------------------------------------------------------------------------

it('GET carrinhos grava disparo e servida quando bate uma regra', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $brindeProduto = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    $brinde = createBrinde(['condicao_valor' => 250, 'brinde_produto_id' => $brindeProduto->id]);

    $this->getJson('/api/carrinhos')->assertOk();

    $this->assertDatabaseCount('brinde_eventos', 2);
    $this->assertDatabaseHas('brinde_eventos', [
        'tipo' => 'disparo',
        'brinde_id' => $brinde->id,
        'produto_brinde_id' => $brindeProduto->id,
    ]);
    $this->assertDatabaseHas('brinde_eventos', [
        'tipo' => 'servida',
        'brinde_id' => $brinde->id,
        'produto_brinde_id' => $brindeProduto->id,
    ]);
});

it('conflito de duas regras grava dois disparos e uma servida (só a vencedora)', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $vencedora = createBrinde(['condicao_valor' => 200, 'prioridade' => 5]);
    $perdedora = createBrinde(['condicao_valor' => 250, 'prioridade' => 1]);

    $this->getJson('/api/carrinhos')->assertOk();

    $disparoIds = BrindeEvento::where('tipo', 'disparo')->pluck('brinde_id')->all();

    expect($disparoIds)->toHaveCount(2)
        ->toContain($vencedora->id, $perdedora->id)
        ->and(BrindeEvento::where('tipo', 'servida')->pluck('brinde_id')->all())->toBe([$vencedora->id]);
});

it('carrinho sem meta não gera nenhum evento', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 50.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2); // subtotal 100
    createBrinde(['condicao_valor' => 250]);

    $this->getJson('/api/carrinhos')->assertOk();

    $this->assertDatabaseCount('brinde_eventos', 0);
});

// ---------------------------------------------------------------------------
// Derive convidado (POST /carrinhos/validacoes) → device_id
// ---------------------------------------------------------------------------

it('validacoes de convidado grava eventos com device_id e usuario nulo', function () {
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'ambos']);

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
        'device_id' => 'guest-brinde-1',
    ])->assertOk();

    $this->assertDatabaseHas('brinde_eventos', [
        'tipo' => 'servida',
        'brinde_id' => $brinde->id,
        'usuario_id' => null,
        'device_id' => 'guest-brinde-1',
        'carrinho_id' => null,
    ]);
});

// ---------------------------------------------------------------------------
// Exclusões
// ---------------------------------------------------------------------------

it('regra suprimida por teto estourado não gera disparo', function () {
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'logado', 'limite_por_cliente' => 1]);

    $pedidoAnterior = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => $cliente->id, 'pedido_id' => $pedidoAnterior->id]);

    $this->getJson('/api/carrinhos')->assertOk();

    $this->assertDatabaseCount('brinde_eventos', 0);
});

it('checkout não grava disparo nem servida (só brinde_resgates)', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3); // subtotal 300
    createBrinde(['condicao_valor' => 250]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $this->assertDatabaseCount('brinde_eventos', 0);
    $this->assertDatabaseCount('brinde_resgates', 1);
});
