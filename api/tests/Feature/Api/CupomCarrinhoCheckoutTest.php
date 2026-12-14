<?php

use App\Models\Carrinho;
use App\Models\CupomUso;
use App\Models\Pedido;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// Helpers locais
// ---------------------------------------------------------------------------

function seedCupomUso(\App\Models\Cupom $cupom, ?int $usuarioId = null): CupomUso
{
    $pedido = Pedido::create([]);

    return CupomUso::create([
        'cupom_id' => $cupom->id,
        'usuario_id' => $usuarioId,
        'pedido_id' => $pedido->id,
        'created_at' => now(),
    ]);
}

// ---------------------------------------------------------------------------
// 1-2. Aplicar cupom (percent / fixed)
// ---------------------------------------------------------------------------

it('aplica cupom percent e calcula o desconto sobre o subtotal', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2); // subtotal 20
    createCupom(['codigo' => 'DESC10', 'tipo' => 'percent', 'valor' => 10]);

    $response = $this->postJson('/api/carrinhos/cupons', ['codigo' => 'desc10'])
        ->assertOk()
        ->assertJsonPath('cupom.codigo', 'DESC10');

    expect((float) $response->json('totais.subtotal'))->toBe(20.0)
        ->and((float) $response->json('totais.desconto'))->toBe(2.0)
        ->and((float) $response->json('totais.total'))->toBe(18.0);
});

it('aplica cupom fixed e limita o desconto ao subtotal', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2); // subtotal 20
    createCupom(['codigo' => 'FIXO50', 'tipo' => 'fixed', 'valor' => 50]);

    $response = $this->postJson('/api/carrinhos/cupons', ['codigo' => 'FIXO50'])->assertOk();

    expect((float) $response->json('totais.subtotal'))->toBe(20.0)
        ->and((float) $response->json('totais.desconto'))->toBe(20.0)
        ->and((float) $response->json('totais.total'))->toBe(0.0);
});

// ---------------------------------------------------------------------------
// 3-4. Remover / substituir
// ---------------------------------------------------------------------------

it('remove o cupom do carrinho via DELETE', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2);
    createCupom(['codigo' => 'DESC10', 'tipo' => 'percent', 'valor' => 10]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DESC10'])->assertOk();

    $response = $this->deleteJson('/api/carrinhos/cupons')
        ->assertOk()
        ->assertJsonPath('cupom', null);

    expect((float) $response->json('totais.desconto'))->toBe(0.0);

    $this->assertDatabaseHas('carrinhos', ['cupom_codigo' => null, 'cupom_id' => null]);
});

it('aplicar um segundo cupom substitui o primeiro (um por carrinho)', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 2); // subtotal 20
    createCupom(['codigo' => 'DESC10', 'tipo' => 'percent', 'valor' => 10]);
    createCupom(['codigo' => 'FIXO5', 'tipo' => 'fixed', 'valor' => 5]);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DESC10'])->assertOk();

    $response = $this->postJson('/api/carrinhos/cupons', ['codigo' => 'FIXO5'])
        ->assertOk()
        ->assertJsonPath('cupom.codigo', 'FIXO5');

    expect((float) $response->json('totais.desconto'))->toBe(5.0);

    $this->assertDatabaseHas('carrinhos', ['cupom_codigo' => 'FIXO5']);
    $this->assertDatabaseCount('carrinhos', 1);
});

// ---------------------------------------------------------------------------
// 5-10. Casos de erro (422, code distinto) — via POST /carrinhos/cupons
// ---------------------------------------------------------------------------

it('rejeita cupom inexistente e cupom soft-deletado com CUPOM_NAO_ENCONTRADO', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'NAOEXISTE'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_NAO_ENCONTRADO');

    $cupom = createCupom(['codigo' => 'SOFTDEL']);
    $cupom->delete();

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'SOFTDEL'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_NAO_ENCONTRADO');
});

it('rejeita cupom inativo com CUPOM_INATIVO', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    createCupom(['codigo' => 'INATIVO', 'ativo' => false]);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'INATIVO'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_INATIVO');
});

it('rejeita cupom expirado com CUPOM_EXPIRADO', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    createCupom(['codigo' => 'EXPIRADO', 'validade' => today('America/Sao_Paulo')->subDay()->toDateString()]);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'EXPIRADO'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_EXPIRADO');
});

it('aceita cupom às 22h de Brasília do último dia e expira à meia-noite (#116)', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    createCupom(['codigo' => 'ULTIMODIA', 'validade' => '2026-12-20']);

    // 22h de Brasília = 01h UTC do dia seguinte.
    $this->travelTo(\Carbon\Carbon::parse('2026-12-20 22:00', 'America/Sao_Paulo'));
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'ULTIMODIA'])->assertOk();

    $this->travelTo(\Carbon\Carbon::parse('2026-12-21 00:01', 'America/Sao_Paulo'));
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'ULTIMODIA'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_EXPIRADO');
});

it('rejeita cupom abaixo do valor mínimo com CUPOM_ABAIXO_MINIMO', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1); // subtotal 10
    createCupom(['codigo' => 'MINIMO', 'valor_minimo' => 100]);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'MINIMO'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_ABAIXO_MINIMO');
});

it('rejeita cupom que atingiu o limite global com CUPOM_LIMITE_GLOBAL', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    $cupom = createCupom(['codigo' => 'GLOBAL1', 'usos_totais' => 1]);
    seedCupomUso($cupom);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'GLOBAL1'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_LIMITE_GLOBAL');
});

it('rejeita cupom que atingiu o limite por cliente com CUPOM_LIMITE_CLIENTE', function () {
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    $cupom = createCupom(['codigo' => 'PORCLIENTE', 'usos_por_cliente' => 1]);
    seedCupomUso($cupom, $cliente->id);

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'PORCLIENTE'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_LIMITE_CLIENTE');
});

// ---------------------------------------------------------------------------
// 11-12. Convidado × limites
// ---------------------------------------------------------------------------

it('convidado com cupom de limite por cliente recebe CUPOM_EXIGE_LOGIN no checkout', function () {
    Mail::fake();
    createAdminRecipient();
    createCupom(['codigo' => 'SOLIDENTIDADE', 'usos_por_cliente' => 1]);
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);

    $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '123',
        'cupom_codigo' => 'SOLIDENTIDADE',
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first())],
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_EXIGE_LOGIN');

    $this->assertDatabaseCount('pedidos', 0);
});

it('convidado usa cupom de limite global via validacoes e pedidos', function () {
    Mail::fake();
    createAdminRecipient();
    createCupom(['codigo' => 'GLOBALGUEST', 'tipo' => 'percent', 'valor' => 10, 'usos_totais' => 5]);
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $payload = cartPayload($catalog['produto'], $catalog['quantidades']->first()); // quantidade 2 => subtotal 20

    $validacao = $this->postJson('/api/carrinhos/validacoes', [
        'cupom_codigo' => 'GLOBALGUEST',
        'produtos' => [$payload],
    ])
        ->assertOk()
        ->assertJsonPath('cupom_erro', null);

    expect((float) $validacao->json('desconto'))->toBe(2.0)
        ->and((float) $validacao->json('total'))->toBe(18.0);

    $response = $this->postJson('/api/pedidos', [
        'nome' => 'Convidado Teste',
        'telefone' => '123',
        'cupom_codigo' => 'GLOBALGUEST',
        'produtos' => [$payload],
    ])->assertOk();

    expect($response->json('cupom_codigo'))->toBe('GLOBALGUEST')
        ->and((float) $response->json('desconto'))->toBe(2.0)
        ->and((float) $response->json('total'))->toBe(18.0);

    $pedido = Pedido::first();
    $this->assertDatabaseHas('cupom_usos', [
        'cupom_id' => $pedido->cupom_id,
        'pedido_id' => $pedido->id,
        'usuario_id' => null,
        'nome' => 'Convidado Teste',
    ]);
});

// ---------------------------------------------------------------------------
// 13. Auto-cura no GET
// ---------------------------------------------------------------------------

it('GET carrinhos derruba cupom que ficou abaixo do mínimo após remover item', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 5); // subtotal 50
    createCupom(['codigo' => 'MINIMO40', 'valor_minimo' => 40]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'MINIMO40'])->assertOk();

    // Reduz a quantidade — subtotal cai para 10, abaixo do mínimo de 40.
    $this->patchJson("/api/carrinhos/itens/{$produto->id}", ['quantidade' => 1])->assertOk();

    $response = $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonPath('cupom', null);

    expect((float) $response->json('totais.desconto'))->toBe(0.0);

    $this->assertDatabaseHas('carrinhos', ['cupom_codigo' => null, 'cupom_id' => null]);
});

// ---------------------------------------------------------------------------
// 14. validacoes revalida
// ---------------------------------------------------------------------------

it('validacoes revalida o cupom do carrinho logado e devolve desconto/total', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 2); // subtotal 20
    createCupom(['codigo' => 'DESC10', 'tipo' => 'percent', 'valor' => 10]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DESC10'])->assertOk();

    $response = $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])],
    ])
        ->assertOk()
        ->assertJsonPath('cupom_erro', null);

    expect((float) $response->json('desconto'))->toBe(2.0)
        ->and((float) $response->json('total'))->toBe(18.0);
});

// ---------------------------------------------------------------------------
// 15-16. Congelamento no checkout
// ---------------------------------------------------------------------------

it('checkout congela cupom_codigo e desconto e grava cupom_usos na mesma transacao', function () {
    Mail::fake();
    createAdminRecipient();
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 2); // subtotal 20
    $cupom = createCupom(['codigo' => 'DESC10', 'tipo' => 'percent', 'valor' => 10]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DESC10'])->assertOk();

    $response = $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])],
    ])->assertOk();

    $pedido = Pedido::first();
    expect($pedido->cupom_codigo)->toBe('DESC10')
        ->and((float) $pedido->desconto)->toBe(2.0)
        ->and($pedido->cupom_id)->toBe($cupom->id);

    $this->assertDatabaseCount('cupom_usos', 1);
    $this->assertDatabaseHas('cupom_usos', [
        'cupom_id' => $cupom->id,
        'usuario_id' => $cliente->id,
        'pedido_id' => $pedido->id,
    ]);
});

it('checkout cobra total = subtotal - desconto, sem passar de zero (clamp)', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 2); // subtotal 20
    createCupom(['codigo' => 'FIXOALTO', 'tipo' => 'fixed', 'valor' => 1000]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'FIXOALTO'])->assertOk();

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])],
    ])->assertOk();

    $pedido = Pedido::first();
    expect((float) $pedido->desconto)->toBe(20.0)
        ->and((float) $pedido->total)->toBe(0.0);
});

// ---------------------------------------------------------------------------
// 17. Dupla aplicação respeitando limite
// ---------------------------------------------------------------------------

it('segundo pedido do mesmo cliente com cupom no limite recebe 422 no checkout', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    createCupom(['codigo' => 'UMSO', 'usos_por_cliente' => 1]);

    addItemAoCarrinho($produto, $quantidade, 2);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'UMSO'])->assertOk();
    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])],
    ])->assertOk();

    $this->assertDatabaseCount('pedidos', 1);

    // Novo carrinho aberto do mesmo cliente tenta usar o mesmo cupom de novo.
    addItemAoCarrinho($produto, $quantidade, 2);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'UMSO'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_LIMITE_CLIENTE');

    $this->assertDatabaseCount('pedidos', 1);
});

// ---------------------------------------------------------------------------
// 18. sincronizacoes descarta cupom inválido sob a identidade
// ---------------------------------------------------------------------------

it('sincronizacoes descarta cupom do buffer que estourou o limite por cliente', function () {
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    $cupom = createCupom(['codigo' => 'JALIMITE', 'usos_por_cliente' => 1]);
    seedCupomUso($cupom, $cliente->id);

    $response = $this->postJson('/api/carrinhos/sincronizacoes', [
        'cupom_codigo' => 'JALIMITE',
        'itens' => [[
            'produto_id' => $produto->id,
            'quantidade_produto_id' => $quantidade->id,
            'quantidade' => 1,
        ]],
    ])
        ->assertOk()
        ->assertJsonPath('cupom', null)
        ->assertJsonCount(1, 'itens');

    expect((float) $response->json('totais.desconto'))->toBe(0.0);

    $this->assertDatabaseHas('carrinhos', ['cupom_codigo' => null, 'cupom_id' => null]);
});

// ---------------------------------------------------------------------------
// 19. economia separado de desconto
// ---------------------------------------------------------------------------

it('economia e desconto aparecem separados nos totais do carrinho', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => 15.0, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 2); // subtotal 20, economia (15-10)*2=10
    createCupom(['codigo' => 'DESC10', 'tipo' => 'percent', 'valor' => 10]);

    $response = $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DESC10'])->assertOk();

    expect((float) $response->json('totais.subtotal'))->toBe(20.0)
        ->and((float) $response->json('totais.economia'))->toBe(10.0)
        ->and((float) $response->json('totais.desconto'))->toBe(2.0)
        ->and((float) $response->json('totais.total'))->toBe(18.0);
});

// ---------------------------------------------------------------------------
// 20. Atomicidade
// ---------------------------------------------------------------------------

it('cupom expirado entre aplicar e submeter: checkout 422, 0 pedidos, 0 cupom_usos, carrinho aberto', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    addItemAoCarrinho($produto, $quantidade, 2);
    $cupom = createCupom(['codigo' => 'VAIEXPIRAR', 'validade' => today('America/Sao_Paulo')->toDateString()]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'VAIEXPIRAR'])->assertOk();

    // Cupom expira (ex.: admin edita a validade) entre aplicar e o checkout.
    $cupom->update(['validade' => today('America/Sao_Paulo')->subDay()->toDateString()]);

    $this->postJson('/api/pedidos', [
        'produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])],
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CUPOM_EXPIRADO');

    $this->assertDatabaseCount('pedidos', 0);
    $this->assertDatabaseCount('cupom_usos', 0);
    $this->assertDatabaseHas('carrinhos', ['status' => 'aberto']);
});

// ---------------------------------------------------------------------------
// Pedido cancelado devolve o uso do cupom (#148)
// ---------------------------------------------------------------------------

it('uso de pedido cancelado não conta no limite global, e volta a contar se o pedido sair do cancelado', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    $cupom = createCupom(['codigo' => 'GLOBAL148', 'usos_totais' => 1]);
    $pedido = Pedido::find(seedCupomUso($cupom)->pedido_id);

    $pedido->transicionarPara(\App\Enums\PedidoStatus::Cancelado);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'GLOBAL148'])->assertOk();

    $pedido->update(['status' => \App\Enums\PedidoStatus::Confirmado]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'GLOBAL148'])
        ->assertStatus(422)->assertJsonPath('code', 'CUPOM_LIMITE_GLOBAL');
});

it('uso de pedido soft-deletado segue contando no limite (só cancelado devolve)', function () {
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 1);
    $cupom = createCupom(['codigo' => 'APAGADO', 'usos_totais' => 1]);
    Pedido::find(seedCupomUso($cupom)->pedido_id)->delete();

    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'APAGADO'])
        ->assertStatus(422)->assertJsonPath('code', 'CUPOM_LIMITE_GLOBAL');
});

it('cancelar o pedido devolve o uso por cliente: o checkout seguinte usa o cupom de novo', function () {
    Mail::fake();
    createAdminRecipient();
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]]);
    $produto = $catalog['produto'];
    $quantidade = $catalog['quantidades']->first();
    createCupom(['codigo' => 'DENOVO', 'usos_por_cliente' => 1]);
    $payload = ['produtos' => [cartPayload($produto, $quantidade, ['quantidade' => 2])]];

    addItemAoCarrinho($produto, $quantidade, 2);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DENOVO'])->assertOk();
    $primeiro = $this->postJson('/api/pedidos', $payload)->assertOk()->json('id');
    Pedido::find($primeiro)->transicionarPara(\App\Enums\PedidoStatus::Cancelado);

    addItemAoCarrinho($produto, $quantidade, 2);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'DENOVO'])->assertOk();
    $segundo = $this->postJson('/api/pedidos', $payload)->assertOk()->json('id');

    expect(Pedido::find($segundo)->cupom_codigo)->toBe('DENOVO')
        ->and(CupomUso::count())->toBe(2);
});
