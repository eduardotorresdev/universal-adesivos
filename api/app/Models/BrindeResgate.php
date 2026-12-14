<?php

namespace App\Models;

use App\Models\Concerns\DePedidoNaoCancelado;
use Illuminate\Database\Eloquent\Model;

class BrindeResgate extends Model
{
    use DePedidoNaoCancelado;

    protected $table = 'brinde_resgates';

    protected $fillable = [
        'brinde_id',
        'usuario_id',
        'pedido_id',
    ];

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
