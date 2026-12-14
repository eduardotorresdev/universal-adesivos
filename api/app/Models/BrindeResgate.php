<?php

namespace App\Models;

use App\Enums\PedidoStatus;
use Illuminate\Database\Eloquent\Model;

class BrindeResgate extends Model
{
    protected $table = 'brinde_resgates';

    protected $fillable = [
        'brinde_id',
        'usuario_id',
        'pedido_id',
    ];

    /** Resgate de pedido cancelado devolve a vaga do limite (ADR 0011, #120): valor derivado, nada é apagado. */
    public function scopeNaoCancelado($query)
    {
        return $query->whereDoesntHave('Pedido', fn ($q) => $q->where('status', PedidoStatus::Cancelado));
    }

    public function Brinde()
    {
        return $this->belongsTo(Brinde::class);
    }

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function Pedido()
    {
        return $this->belongsTo(Pedido::class);
    }
}
