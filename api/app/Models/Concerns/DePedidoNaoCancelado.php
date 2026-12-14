<?php

namespace App\Models\Concerns;

use App\Enums\PedidoStatus;

/**
 * Uso/resgate preso a um pedido (`pedido_id`): o de pedido cancelado devolve a vaga do limite
 * (ADR 0011 #120 brinde, ADR 0010 #148 cupom). Valor derivado: nada é apagado e, se o pedido
 * deixar de estar cancelado, volta a contar. O que decide é o status: pedido soft-deleted conta
 * se não estiver cancelado, e cancelado devolve a vaga mesmo excluído (withTrashed).
 */
trait DePedidoNaoCancelado
{
    public function scopeNaoCancelado($query)
    {
        return $query->whereDoesntHave('Pedido', fn ($q) => $q->withTrashed()->where('status', PedidoStatus::Cancelado));
    }
}
