<?php

use App\Models\Pedido;
use App\Models\PedidoProduto;

// Issue #16: dinheiro do pedido sai com 2 casas, sem ruído de float (170.29999999999998).

function pedidoComItens(array $itens): Pedido
{
    $catalog = makeCatalogProduct();
    $pedido = Pedido::query()->create(['nome' => 'Cliente', 'telefone' => '(85) 99999-9999', 'status' => 'confirmado', 'desconto' => 0]);

    foreach ($itens as [$price, $prevPrice, $qtd]) {
        $item = PedidoProduto::query()->create([
            'title' => 'Item', 'quantidade' => $qtd, 'categoria_id' => $catalog['categoria']->id, 'pedido_id' => $pedido->id,
        ]);
        $item->quantidades()->create(['price' => $price, 'prev_price' => $prevPrice, 'quantidade' => 1, 'quantidade_tipo_id' => $catalog['tipo']->id]);
    }

    return $pedido->fresh();
}

it('valor, subtotal, total, economia e total_unitario saem com 2 casas, sem ruído de float', function () {
    // 0.1 + 0.2 = 0.30000000000000004 em float cru; economia: (0.5-0.1) + (0.7-0.2) = 0.9000000000000001.
    $pedido = pedidoComItens([[0.1, 0.5, 1], [0.2, 0.7, 1]]);

    expect(json_encode($pedido->valor))->toBe('0.3')
        ->and(json_encode($pedido->subtotal))->toBe('0.3')
        ->and(json_encode($pedido->total))->toBe('0.3')
        ->and(json_encode($pedido->economia))->toBe('0.9')
        ->and(json_encode($pedido->total_unitario))->toBe('0.3');
});

it('o JSON do pedido na API não traz float cru nos campos de dinheiro', function () {
    $pedido = pedidoComItens([[0.1, null, 1], [0.2, null, 1]]);
    actingAsAdmin();

    $json = $this->getJson("/api/pedidos/{$pedido->id}")->assertOk()->json();

    foreach (['valor', 'subtotal', 'total', 'economia', 'total_unitario'] as $campo) {
        expect((float) $json[$campo])->toBe(round((float) $json[$campo], 2), $campo);
    }
    expect((float) $json["valor"])->toBe(0.3);
});

it('price do item do pedido é arredondado a 2 casas', function () {
    $pedido = pedidoComItens([[0.1, null, 3]]); // 0.1 * 3 = 0.30000000000000004

    expect(json_encode($pedido->Produtos->first()->price))->toBe('0.3');
});
