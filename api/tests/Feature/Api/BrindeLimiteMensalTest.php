<?php

use App\Enums\PedidoStatus;
use App\Models\Pedido;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;

// #154: "caixa de grampo" — 1 por pedido acima do mínimo, no máximo 1 por cliente por mês (calendário de Brasília).

beforeEach(function () {
    Mail::fake();
    createAdminRecipient();
});

function brindeMensal(): array
{
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde([
        'nome' => 'Caixa de grampo',
        'condicao_valor' => 250,
        'limite_por_cliente' => 1,
        'limite_por_cliente_periodo' => 'mes',
        'limite_total' => 50,
    ]);

    return [$catalog, $brinde, ['produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])]]];
}

function emBrasilia(string $quando): void
{
    test()->travelTo(Carbon::parse($quando, 'America/Sao_Paulo'));
}

it('o segundo pedido no mesmo mês não ganha, e o carrinho avisa que já ganhou este mês', function () {
    actingAsCliente();
    [$catalog, $brinde, $payload] = brindeMensal();

    emBrasilia('2026-12-02 10:00');
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde.brinde_id'))->toBe($brinde->id);

    emBrasilia('2026-12-28 18:00');
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3);
    $carrinho = $this->getJson('/api/carrinhos')->assertOk();
    expect($carrinho->json('brinde'))->toBeNull()
        ->and($carrinho->json('totais.brinde_ja_ganho_no_mes.brinde_id'))->toBe($brinde->id)
        ->and($carrinho->json('totais.brinde_ja_ganho_no_mes.nome'))->toBe('Caixa de grampo');

    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde'))->toBeNull();
    $this->assertDatabaseCount('brinde_resgates', 1);
});

it('o pedido no mês seguinte ganha de novo (virada do mês no horário de Brasília)', function () {
    actingAsCliente();
    [, $brinde, $payload] = brindeMensal();

    // 31/12 23:30 em Brasília já é 01/01 em UTC: ainda é dezembro para a regra.
    emBrasilia('2026-12-31 23:30');
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde.brinde_id'))->toBe($brinde->id);

    emBrasilia('2027-01-01 00:30');
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde.brinde_id'))->toBe($brinde->id);

    emBrasilia('2027-01-20 12:00');
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde'))->toBeNull();
    $this->assertDatabaseCount('brinde_resgates', 2);
});

it('pedido cancelado devolve a vaga do mês', function () {
    actingAsCliente();
    [, $brinde, $payload] = brindeMensal();

    emBrasilia('2026-12-05 09:00');
    $primeiro = $this->postJson('/api/pedidos', $payload)->assertOk();
    expect($primeiro->json('brinde.brinde_id'))->toBe($brinde->id);
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde'))->toBeNull();

    Pedido::whereHas('Produtos', fn ($q) => $q->where('brinde', true))->firstOrFail()->transicionarPara(PedidoStatus::Cancelado);

    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde.brinde_id'))->toBe($brinde->id);
});

it('sem o período, o limite por cliente continua contando a vida toda', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brinde = createBrinde(['condicao_valor' => 250, 'limite_por_cliente' => 1]);
    $payload = ['produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])]];

    emBrasilia('2026-11-10 10:00');
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde.brinde_id'))->toBe($brinde->id);
    emBrasilia('2026-12-10 10:00');
    expect($this->postJson('/api/pedidos', $payload)->assertOk()->json('brinde'))->toBeNull()
        ->and($brinde->fresh()->limite_por_cliente_periodo)->toBe(\App\Enums\PeriodoLimiteBrinde::Sempre);
});

it('o CMS grava o período e recusa valor fora de sempre/mes', function () {
    actingAsAdmin();
    $base = [
        'nome' => 'Caixa de grampo',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => makeCatalogProduct(['title' => 'Grampo'])['produto']->id,
        'publico' => 'ambos',
        'limite_por_cliente' => 1,
    ];

    $this->postJson('/api/brindes', $base + ['limite_por_cliente_periodo' => 'ano'])
        ->assertUnprocessable()->assertJsonValidationErrors(['limite_por_cliente_periodo']);
    $this->postJson('/api/brindes', $base + ['limite_por_cliente_periodo' => 'mes'])->assertOk();
    $this->assertDatabaseHas('brindes', ['nome' => 'Caixa de grampo', 'limite_por_cliente_periodo' => 'mes']);
});
