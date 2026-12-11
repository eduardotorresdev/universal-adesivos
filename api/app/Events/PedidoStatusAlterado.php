<?php

namespace App\Events;

use App\Enums\PedidoStatus;
use App\Models\Pedido;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PedidoStatusAlterado
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Pedido $pedido,
        public ?PedidoStatus $de,
        public PedidoStatus $para,
        public ?int $autorId,
    ) {
    }
}
