<?php

namespace App\Models;

use App\Models\Concerns\DePedidoNaoCancelado;
use Illuminate\Database\Eloquent\Model;

class CupomUso extends Model
{
    use DePedidoNaoCancelado;

    public $timestamps = false;

    protected $table = 'cupom_usos';

    protected $fillable = [
        'cupom_id',
        'usuario_id',
        'pedido_id',
        'nome',
        'telefone',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function Cupom()
    {
        return $this->belongsTo(Cupom::class);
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
