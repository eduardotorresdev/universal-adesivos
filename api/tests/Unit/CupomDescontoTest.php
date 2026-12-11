<?php

use App\Enums\TipoCupom;
use App\Models\Cupom;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Services\Cupom\CupomResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function cupomNaoSalvo(TipoCupom $tipo, float $valor): Cupom
{
    $cupom = new Cupom();
    $cupom->tipo = $tipo;
    $cupom->valor = $valor;

    return $cupom;
}

it('computeDesconto percent arredonda a 2 casas', function () {
    $cupom = cupomNaoSalvo(TipoCupom::Percent, 15);

    expect(CupomResolver::computeDesconto($cupom, 19.99))->toBe(3.0);
});

it('computeDesconto fixed nunca passa do subtotal (min)', function () {
    $cupom = cupomNaoSalvo(TipoCupom::Fixed, 15);

    expect(CupomResolver::computeDesconto($cupom, 20.0))->toBe(15.0)
        ->and(CupomResolver::computeDesconto($cupom, 10.0))->toBe(10.0);
});

it('total do pedido clampa em zero quando o desconto excede o subtotal', function () {
    $catalog = makeCatalogProduct();
    $tipo = $catalog['tipo'];
    $pedido = Pedido::create([]);
    $pedidoProduto = PedidoProduto::create([
        'title' => 'Produto',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 1,
        'pedido_id' => $pedido->id,
    ]);
    $pedidoProduto->quantidades()->create([
        'prev_price' => null,
        'price' => 10.0,
        'quantidade_tipo_id' => $tipo->id,
        'quantidade' => 1,
        'produto_id' => $pedidoProduto->id,
    ]);
    $pedido->update(['desconto' => 50]);

    $pedido = $pedido->fresh();
    expect($pedido->subtotal)->toBe(10.0)
        ->and($pedido->total)->toBe(0.0);
});

it('economia independe do desconto do cupom', function () {
    $catalog = makeCatalogProduct();
    $tipo = $catalog['tipo'];
    $pedido = Pedido::create(['desconto' => 100]);
    $pedidoProduto = PedidoProduto::create([
        'title' => 'Produto',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 2,
        'pedido_id' => $pedido->id,
    ]);
    $pedidoProduto->quantidades()->create([
        'prev_price' => 20.0,
        'price' => 15.0,
        'quantidade_tipo_id' => $tipo->id,
        'quantidade' => 2,
        'produto_id' => $pedidoProduto->id,
    ]);

    $pedido = $pedido->fresh();
    expect($pedido->economia)->toBe(10.0)
        ->and($pedido->subtotal)->toBe(30.0)
        ->and($pedido->total)->toBe(0.0);
});
