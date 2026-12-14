<?php

use App\Models\BrindeResgate;
use App\Models\Pedido;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// Derive no carrinho (auth, DB real)
// ---------------------------------------------------------------------------

it('GET carrinhos devolve brinde derivado quando a meta é atingida', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $brindeProduto = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    $brinde = createBrinde(['condicao_valor' => 250, 'brinde_produto_id' => $brindeProduto->id]);

    $response = $this->getJson('/api/carrinhos')->assertOk();

    expect($response->json('brinde.brinde_id'))->toBe($brinde->id)
        ->and($response->json('brinde.produto.id'))->toBe($brindeProduto->id);
});

it('GET carrinhos sem meta devolve brinde null e hint de próximo', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 50.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2); // subtotal 100
    createBrinde(['condicao_valor' => 250]);

    $response = $this->getJson('/api/carrinhos')->assertOk();

    expect($response->json('brinde'))->toBeNull()
        ->and((float) $response->json('totais.proximo_brinde.falta'))->toBe(150.0);
});

it('remover item gatilho tira o brinde na próxima leitura', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3); // subtotal 300
    createBrinde(['condicao_valor' => 250]);

    $this->getJson('/api/carrinhos')->assertOk();
    expect($this->getJson('/api/carrinhos')->json('brinde'))->not->toBeNull();

    $this->patchJson("/api/carrinhos/itens/{$produto->id}", ['quantidade' => 1])->assertOk(); // subtotal 100

    $this->getJson('/api/carrinhos')->assertOk()->assertJsonPath('brinde', null);
});

it('brinde usa subtotal bruto e ignora o desconto do cupom', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 130.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2); // subtotal bruto 260
    $brinde = createBrinde(['condicao_valor' => 250]);
    createCupom(['codigo' => 'DESC50', 'tipo' => 'fixed', 'valor' => 50]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DESC50'])->assertOk();

    $response = $this->getJson('/api/carrinhos')->assertOk();

    expect($response->json('brinde.brinde_id'))->toBe($brinde->id)
        ->and((float) $response->json('totais.total'))->toBe(210.0);
});

it('brinde logado não aparece para convidado via validações', function () {
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    createBrinde(['condicao_valor' => 250, 'publico' => 'logado']);

    $response = $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk();

    expect($response->json('brinde'))->toBeNull();
});

// ---------------------------------------------------------------------------
// Teto (global vs por-cliente)
// ---------------------------------------------------------------------------

it('teto por cliente estourado remove o brinde logado', function () {
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'logado', 'limite_por_cliente' => 1]);

    $pedidoAnterior = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => $cliente->id, 'pedido_id' => $pedidoAnterior->id]);

    $response = $this->getJson('/api/carrinhos')->assertOk();

    expect($response->json('brinde'))->toBeNull();
});

it('teto por cliente conta só o próprio cliente', function () {
    $outroCliente = createCliente();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'logado', 'limite_por_cliente' => 1]);

    $pedidoOutro = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => $outroCliente->id, 'pedido_id' => $pedidoOutro->id]);

    $response = $this->getJson('/api/carrinhos')->assertOk();

    expect($response->json('brinde.brinde_id'))->toBe($brinde->id);
});

it('teto global estourado remove o brinde convidado', function () {
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_total' => 2]);

    $pedido1 = Pedido::create([]);
    $pedido2 = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => null, 'pedido_id' => $pedido1->id]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => null, 'pedido_id' => $pedido2->id]);

    $response = $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk();

    expect($response->json('brinde'))->toBeNull();
});

// ---------------------------------------------------------------------------
// Freeze no checkout
// ---------------------------------------------------------------------------

it('checkout congela linha de brinde preço zero e grava brinde_resgates', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3); // subtotal 300
    $brindeProduto = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    $brinde = createBrinde(['condicao_valor' => 250, 'brinde_produto_id' => $brindeProduto->id]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::first();
    $linhaBrinde = $pedido->Produtos()->where('brinde', true)->first();

    expect($linhaBrinde)->not->toBeNull()
        ->and($linhaBrinde->brinde_id)->toBe($brinde->id)
        ->and((float) $linhaBrinde->quantidades->price)->toBe(0.0);

    $this->assertDatabaseCount('brinde_resgates', 1);
    $this->assertDatabaseHas('brinde_resgates', [
        'brinde_id' => $brinde->id,
        'usuario_id' => $cliente->id,
        'pedido_id' => $pedido->id,
    ]);
});

it('linha de brinde fica fora de subtotal, economia e total do pedido', function () {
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

    $pedido = Pedido::first()->fresh();

    expect((float) $pedido->subtotal)->toBe(300.0)
        ->and((float) $pedido->total)->toBe(300.0)
        ->and((float) $pedido->economia)->toBe(0.0)
        ->and($pedido->volumes)->toBe(4); // 3 pagos + 1 brinde
});

it('brinde é aditivo quando o gatilho é o próprio produto-brinde', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3); // subtotal 300

    $brinde = createBrinde([
        'condicao_tipo' => 'produto_gatilho',
        'condicao_produto_id' => $produto->id,
        'condicao_quantidade' => 3,
        'condicao_valor' => null,
        'brinde_produto_id' => $produto->id,
    ]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::first();
    $linhaPaga = $pedido->Produtos()->where('brinde', false)->first();
    $linhaBrinde = $pedido->Produtos()->where('brinde', true)->first();

    expect($linhaPaga)->not->toBeNull()
        ->and((float) $linhaPaga->quantidades->price)->toBe(100.0)
        ->and($linhaBrinde)->not->toBeNull()
        ->and($linhaBrinde->brinde_id)->toBe($brinde->id)
        ->and((float) $linhaBrinde->quantidades->price)->toBe(0.0);
});

it('pedido congela o brinde imune a edição posterior da regra', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3);
    $brinde = createBrinde(['condicao_valor' => 250]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::first();
    $brinde->update(['ativo' => false]);

    $pedidoFresco = Pedido::with('Produtos')->find($pedido->id);

    expect($pedidoFresco->Produtos->where('brinde', true)->count())->toBe(1);
});

it('sem meta não cria linha de brinde nem resgate', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 2); // subtotal 20
    createBrinde(['condicao_valor' => 250]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])],
    ])->assertOk();

    $pedido = Pedido::first();

    expect($pedido->Produtos()->where('brinde', true)->count())->toBe(0);
    $this->assertDatabaseCount('brinde_resgates', 0);
});

it('teto estourado no fechamento não concede brinde', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3); // subtotal 300
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'logado', 'limite_por_cliente' => 1]);

    $pedidoAnterior = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => $cliente->id, 'pedido_id' => $pedidoAnterior->id]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::where('id', '!=', $pedidoAnterior->id)->first();

    expect($pedido->Produtos()->where('brinde', true)->count())->toBe(0);
    $this->assertDatabaseCount('brinde_resgates', 1); // só o resgate anterior
});

it('guest recebe brinde convidado no checkout e grava resgate com o Contato do telefone', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado']);

    $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '123',
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::first();

    expect($pedido->Produtos()->where('brinde', true)->count())->toBe(1);
    $this->assertDatabaseHas('brinde_resgates', [
        'brinde_id' => $brinde->id,
        'usuario_id' => $pedido->usuario_id, // Contato (tipo 3) — base do limite por cliente
        'pedido_id' => $pedido->id,
    ]);
});

it('guest não recebe brinde de público logado', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    createBrinde(['condicao_valor' => 250, 'publico' => 'logado']);

    $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '123',
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])->assertOk();

    $pedido = Pedido::first();

    expect($pedido->Produtos()->where('brinde', true)->count())->toBe(0);
});

// ---------------------------------------------------------------------------
// Atomicidade
// ---------------------------------------------------------------------------

it('checkout com cupom inválido não grava brinde_resgates', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 3); // subtotal 300
    createBrinde(['condicao_valor' => 250]);
    $cupom = createCupom(['codigo' => 'VAIEXPIRAR', 'validade' => today('America/Sao_Paulo')->toDateString()]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'VAIEXPIRAR'])->assertOk();

    $cupom->update(['validade' => today('America/Sao_Paulo')->subDay()->toDateString()]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 3])],
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_EXPIRADO');

    $this->assertDatabaseCount('pedidos', 0);
    $this->assertDatabaseCount('brinde_resgates', 0);
});

it('resposta do checkout traz o brinde concedido', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado']);

    $response = $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '123',
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk();

    expect($response->json('id'))->toBe(Pedido::first()->id)
        ->and($response->json('brinde.brinde_id'))->toBe($brinde->id);
});

it('limite_total já consumido: pedido criado e brinde null na resposta', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_total' => 1]);
    $anterior = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => null, 'pedido_id' => $anterior->id]);

    $response = $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '123',
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk();

    expect($response->json('id'))->not->toBe($anterior->id)
        ->and($response->json())->toHaveKey('brinde')
        ->and($response->json('brinde'))->toBeNull();
});

// ---------------------------------------------------------------------------
// Limites independentes do público (emenda ADR 0011)
// ---------------------------------------------------------------------------

function pedidoConvidado(array $catalog, string $telefone = '11987654321')
{
    return test()->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => $telefone,
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk();
}

it('convidado com o mesmo telefone ganha 1x com limite_por_cliente=1', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_por_cliente' => 1]);

    expect(pedidoConvidado($catalog)->json('brinde.brinde_id'))->toBe($brinde->id)
        ->and(pedidoConvidado($catalog)->json('brinde'))->toBeNull()
        ->and(pedidoConvidado($catalog, '21987654321')->json('brinde.brinde_id'))->toBe($brinde->id);

    $contatoId = Pedido::first()->usuario_id;
    expect($contatoId)->not->toBeNull();
    $this->assertDatabaseHas('brinde_resgates', ['brinde_id' => $brinde->id, 'usuario_id' => $contatoId]);
    $this->assertDatabaseCount('brinde_resgates', 2);
});

it('logado com limite_por_cliente=1 ganha só 1x (público ambos)', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'ambos', 'limite_por_cliente' => 1]);
    $payload = ['produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])]];

    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde.brinde_id'))->toBe($brinde->id)
        ->and($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde'))->toBeNull();
});

it('limite_total segue global entre clientes diferentes', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_total' => 1]);

    expect(pedidoConvidado($catalog)->json('brinde'))->not->toBeNull()
        ->and(pedidoConvidado($catalog, '21987654321')->json('brinde'))->toBeNull();
});

it('os dois limites juntos: por cliente barra o repetido, total barra o excedente', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_por_cliente' => 1, 'limite_total' => 2]);

    expect(pedidoConvidado($catalog, '11911111111')->json('brinde'))->not->toBeNull()
        ->and(pedidoConvidado($catalog, '11911111111')->json('brinde'))->toBeNull()
        ->and(pedidoConvidado($catalog, '11922222222')->json('brinde'))->not->toBeNull()
        ->and(pedidoConvidado($catalog, '11933333333')->json('brinde'))->toBeNull();
});

it('preview do convidado sem identidade ainda mostra o brinde limitado por cliente', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_por_cliente' => 1]);
    pedidoConvidado($catalog); // o telefone já resgatou

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk()->assertJsonPath('brinde.brinde_id', $brinde->id);
});

// Simula o outro checkout gravando o último resgate logo depois de o resolver ter lido o teto.
function resgateConcorrente(int $brindeId): void
{
    app()->instance(\App\Services\Brinde\BrindeResolver::class, new class(app(\App\Services\Catalogo\LiveProdutoLookup::class), app(\App\Services\CategoriaArvoreService::class), $brindeId) extends \App\Services\Brinde\BrindeResolver
    {
        public function __construct($lookup, $arvore, private int $brindeId)
        {
            parent::__construct($lookup, $arvore);
        }

        public function avaliar(\Illuminate\Support\Collection $linhas, float $subtotalBruto, ?\App\Models\Usuario $user, ?int $clienteId = null): array
        {
            $resultado = parent::avaliar($linhas, $subtotalBruto, $user, $clienteId);
            BrindeResgate::create(['brinde_id' => $this->brindeId, 'usuario_id' => $clienteId, 'pedido_id' => Pedido::create([])->id]);

            return $resultado;
        }
    });
}

it('limite_total consumido por checkout simultâneo entre a avaliação e a gravação: pedido sai sem brinde (#117)', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_total' => 1]);

    resgateConcorrente($brinde->id);

    $response = pedidoConvidado($catalog);

    expect($response->json('brinde'))->toBeNull()
        ->and(BrindeResgate::where('brinde_id', $brinde->id)->count())->toBe(1)
        ->and(\App\Models\PedidoProduto::where('pedido_id', $response->json('id'))->where('brinde', true)->exists())->toBeFalse();
});

// ---------------------------------------------------------------------------
// Pedido cancelado devolve o limite (#120)
// ---------------------------------------------------------------------------

it('resgate de pedido cancelado não conta no teto por cliente', function () {
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'logado', 'limite_por_cliente' => 1]);

    $pedido = Pedido::create(['status' => \App\Enums\PedidoStatus::Confirmado]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => $cliente->id, 'pedido_id' => $pedido->id]);
    expect($this->getJson('/api/carrinhos')->json('brinde'))->toBeNull();

    $pedido->transicionarPara(\App\Enums\PedidoStatus::Cancelado);

    expect($this->getJson('/api/carrinhos')->json('brinde.brinde_id'))->toBe($brinde->id);
});

it('pedido cancelado libera vaga do limite_total no checkout', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_total' => 1]);
    $cancelado = Pedido::create(['status' => \App\Enums\PedidoStatus::Cancelado]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => null, 'pedido_id' => $cancelado->id]);

    expect(pedidoConvidado($catalog)->json('brinde.brinde_id'))->toBe($brinde->id)
        ->and(pedidoConvidado($catalog, '11900000000')->json('brinde'))->toBeNull();
});

it('duplo envio do mesmo cliente: o segundo checkout recontado no lock sai sem brinde (#120)', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'logado', 'limite_por_cliente' => 1]);
    resgateConcorrente($brinde->id);

    $response = $this->postJson('/api/pedidos', ['produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])]])->assertOk();

    expect($response->json('brinde'))->toBeNull()
        ->and(BrindeResgate::where('brinde_id', $brinde->id)->count())->toBe(1);
});

it('resgate de pedido soft-deletado segue contando no teto (só cancelado devolve)', function () {
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'publico' => 'convidado', 'limite_total' => 1]);
    $apagado = Pedido::create([]);
    BrindeResgate::create(['brinde_id' => $brinde->id, 'usuario_id' => null, 'pedido_id' => $apagado->id]);
    $apagado->delete();

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])],
    ])->assertOk()->assertJsonPath('brinde', null);
});
