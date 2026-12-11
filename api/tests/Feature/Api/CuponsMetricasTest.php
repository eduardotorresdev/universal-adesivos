<?php

use App\Models\Cupom;
use App\Models\CupomUso;
use App\Models\Pedido;

// ---------------------------------------------------------------------------
// Helpers locais
// ---------------------------------------------------------------------------

function seedUsoMetricas(Cupom $cupom, array $overrides = []): CupomUso
{
    $pedido = Pedido::create([
        'desconto' => $overrides['desconto'] ?? 0,
        'cupom_id' => $cupom->id,
    ]);

    return CupomUso::create([
        'cupom_id' => $cupom->id,
        'usuario_id' => $overrides['usuario_id'] ?? null,
        'pedido_id' => $pedido->id,
        'nome' => $overrides['nome'] ?? null,
        'telefone' => $overrides['telefone'] ?? null,
        'created_at' => $overrides['created_at'] ?? now(),
    ]);
}

// ---------------------------------------------------------------------------
// Autorização
// ---------------------------------------------------------------------------

it('requires admin on the resgates endpoint', function () {
    $cupom = createCupom();

    $this->getJson("/api/cupons/{$cupom->id}/usos")->assertUnauthorized();

    actingAsCliente();
    $this->getJson("/api/cupons/{$cupom->id}/usos")->assertForbidden();
});

it('returns 404 for a nonexistent cupom', function () {
    actingAsAdmin();

    $this->getJson('/api/cupons/999999/usos')->assertNotFound();
});

// ---------------------------------------------------------------------------
// Resumo
// ---------------------------------------------------------------------------

it('sums total resgates and unique clientes', function () {
    actingAsAdmin();
    $cupom = createCupom();
    $cliente = createCliente();

    seedUsoMetricas($cupom, ['usuario_id' => $cliente->id]);
    seedUsoMetricas($cupom, ['usuario_id' => $cliente->id]);
    seedUsoMetricas($cupom, ['usuario_id' => createCliente()->id]);

    $response = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk();

    expect($response->json('resumo.total_usos'))->toBe(3)
        ->and($response->json('resumo.clientes_unicos'))->toBe(2);
});

it('counts convidados as compradores únicos by nome/telefone', function () {
    actingAsAdmin();
    $cupom = createCupom();

    // Mesmo convidado duas vezes + um convidado diferente + um cliente logado.
    seedUsoMetricas($cupom, ['nome' => 'João', 'telefone' => '(11) 99999-0000']);
    seedUsoMetricas($cupom, ['nome' => 'joão ', 'telefone' => '11999990000']);
    seedUsoMetricas($cupom, ['nome' => 'Ana', 'telefone' => '11888880000']);
    seedUsoMetricas($cupom, ['usuario_id' => createCliente()->id]);

    $response = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk();

    expect($response->json('resumo.total_usos'))->toBe(4)
        ->and($response->json('resumo.clientes_unicos'))->toBe(3);
});

it('returns a null desconto_total when no pedido has a persisted desconto', function () {
    actingAsAdmin();
    $cupom = createCupom();

    // Pedidos cancelados (soft-delete): a relação devolve null e o desconto
    // dos resgates deixa de ser computável.
    Pedido::find(seedUsoMetricas($cupom)->pedido_id)->delete();
    Pedido::find(seedUsoMetricas($cupom)->pedido_id)->delete();

    $response = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk();

    expect($response->json('resumo.total_usos'))->toBe(2)
        ->and($response->json('resumo.desconto_total'))->toBeNull();
});

it('sums the frozen desconto from pedidos, not recalculated from the cupom', function () {
    actingAsAdmin();
    $cupom = createCupom(['valor' => 999]);

    seedUsoMetricas($cupom, ['desconto' => 15.00]);
    seedUsoMetricas($cupom, ['desconto' => 30.00]);

    $response = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk();

    expect((float) $response->json('resumo.desconto_total'))->toBe(45.00);
});

it('marks a guest resgate as convidado and uses the buffer name', function () {
    actingAsAdmin();
    $cupom = createCupom();

    seedUsoMetricas($cupom, ['nome' => 'João', 'telefone' => '11999990000']);

    $item = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk()->json('usos.0');

    expect($item['convidado'])->toBeTrue()
        ->and($item['cliente'])->toBe('João')
        ->and($item['contato'])->toBe('11999990000');
});

it('exposes nome and email for a logged cliente resgate', function () {
    actingAsAdmin();
    $cupom = createCupom();
    $cliente = createCliente(['nome' => 'Maria Cliente', 'email' => 'maria@example.test']);

    seedUsoMetricas($cupom, ['usuario_id' => $cliente->id]);

    $item = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk()->json('usos.0');

    expect($item['convidado'])->toBeFalse()
        ->and($item['cliente'])->toBe('Maria Cliente')
        ->and($item['contato'])->toBe('maria@example.test');
});

// ---------------------------------------------------------------------------
// Período e série diária (seletor de período da aba de métricas do CMS)
// ---------------------------------------------------------------------------

it('filters resgates by de/ate period', function () {
    actingAsAdmin();
    $cupom = createCupom();

    seedUsoMetricas($cupom, ['desconto' => 10, 'created_at' => now()->subDays(40)]);
    seedUsoMetricas($cupom, ['desconto' => 20, 'created_at' => now()->subDays(2)]);

    $de = now()->subDays(7)->toDateString();
    $ate = now()->toDateString();

    $response = $this->getJson("/api/cupons/{$cupom->id}/usos?de={$de}&ate={$ate}")->assertOk();

    expect($response->json('resumo.total_usos'))->toBe(1)
        ->and((float) $response->json('resumo.desconto_total'))->toBe(20.00)
        ->and($response->json('usos'))->toHaveCount(1);
});

it('returns a daily serie ordered by dia', function () {
    actingAsAdmin();
    $cupom = createCupom();

    seedUsoMetricas($cupom, ['desconto' => 10, 'created_at' => now()->subDays(1)]);
    seedUsoMetricas($cupom, ['desconto' => 5, 'created_at' => now()]);
    seedUsoMetricas($cupom, ['desconto' => 5, 'created_at' => now()]);

    $serie = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk()->json('serie');

    expect($serie)->toHaveCount(2)
        ->and($serie[0]['dia'])->toBe(now()->subDays(1)->toDateString())
        ->and($serie[0]['resgates'])->toBe(1)
        ->and($serie[1]['dia'])->toBe(now()->toDateString())
        ->and($serie[1]['resgates'])->toBe(2)
        ->and((float) $serie[1]['desconto'])->toBe(10.00);
});

it('returns a zeroed resumo and an empty list for a cupom with no resgates', function () {
    actingAsAdmin();
    $cupom = createCupom();

    $response = $this->getJson("/api/cupons/{$cupom->id}/usos")->assertOk();

    expect($response->json('resumo.total_usos'))->toBe(0)
        ->and($response->json('resumo.clientes_unicos'))->toBe(0)
        ->and((float) $response->json('resumo.desconto_total'))->toBe(0.0)
        ->and($response->json('usos'))->toBe([]);
});
