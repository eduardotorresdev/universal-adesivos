<?php

use App\Enums\PedidoStatus;

// ---------------------------------------------------------------------------
// 14. PedidoStatus::pipeline() exclui cancelado e mantém ordem
// ---------------------------------------------------------------------------

it('pedido_status_pipeline_exclui_cancelado_e_mantem_ordem', function () {
    $pipeline = PedidoStatus::pipeline();

    expect($pipeline)->toBe([
        PedidoStatus::Confirmado,
        PedidoStatus::EmSeparacao,
        PedidoStatus::Separado,
        PedidoStatus::Entregue,
    ]);

    expect(in_array(PedidoStatus::Cancelado, $pipeline))->toBeFalse();
});

it('pedido_status_label_mapeia_cada_case', function () {
    expect(PedidoStatus::Confirmado->label())->toBe('Confirmado');
    expect(PedidoStatus::EmSeparacao->label())->toBe('Em separação');
    expect(PedidoStatus::Separado->label())->toBe('Separado');
    expect(PedidoStatus::Entregue->label())->toBe('Entregue');
    expect(PedidoStatus::Cancelado->label())->toBe('Cancelado');
});

it('pedido_status_badge_class_mapeia_cada_case', function () {
    expect(PedidoStatus::Confirmado->badgeClass())->toBe('info');
    expect(PedidoStatus::EmSeparacao->badgeClass())->toBe('warning');
    expect(PedidoStatus::Separado->badgeClass())->toBe('warning');
    expect(PedidoStatus::Entregue->badgeClass())->toBe('success');
    expect(PedidoStatus::Cancelado->badgeClass())->toBe('danger');
});
