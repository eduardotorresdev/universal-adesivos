<?php

use App\Enums\PedidoStatus;
use App\Models\BrindeResgate;
use App\Models\CupomUso;
use App\Models\Pedido;

// Trait DePedidoNaoCancelado (#120 brinde, #148 cupom): o status decide, com ou sem soft delete.
it('cancelado e excluído devolve a vaga; excluído sem cancelar segue contando (cupom e brinde)', function () {
    $cupom = createCupom(['codigo' => 'TRAIT148']);
    $brinde = createBrinde();
    $canceladoExcluido = Pedido::create(['status' => PedidoStatus::Cancelado]);
    $soExcluido = Pedido::create(['status' => PedidoStatus::Confirmado]);

    foreach ([$canceladoExcluido, $soExcluido] as $pedido) {
        CupomUso::create(['cupom_id' => $cupom->id, 'pedido_id' => $pedido->id, 'created_at' => now()]);
        BrindeResgate::create(['brinde_id' => $brinde->id, 'pedido_id' => $pedido->id]);
        $pedido->delete();
    }

    expect(CupomUso::naoCancelado()->pluck('pedido_id')->all())->toBe([$soExcluido->id])
        ->and(BrindeResgate::naoCancelado()->pluck('pedido_id')->all())->toBe([$soExcluido->id]);
});
