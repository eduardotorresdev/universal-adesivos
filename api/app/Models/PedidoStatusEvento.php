<?php

namespace App\Models;

use App\Enums\PedidoStatus;
use Illuminate\Database\Eloquent\Model;

class PedidoStatusEvento extends Model
{
    protected $table = 'pedido_status_eventos';

    const UPDATED_AT = null;

    protected $fillable = ['pedido_id', 'de', 'para', 'autor_id'];

    protected $casts = [
        'de' => PedidoStatus::class,
        'para' => PedidoStatus::class,
    ];

    protected $hidden = ['id', 'pedido_id', 'autor_id', 'updated_at'];

    public function Pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function Autor()
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }
}
