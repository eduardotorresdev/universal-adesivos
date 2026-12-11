<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Carrinho extends Model
{
    protected $fillable = [
        'usuario_id',
        'status',
        'convertido_pedido_id',
        'cupom_codigo',
        'cupom_id',
    ];

    protected $hidden = ['created_at', 'deleted_at', 'aberto_usuario_id'];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function Itens()
    {
        return $this->hasMany(CarrinhoItem::class);
    }

    public function Cupom()
    {
        return $this->belongsTo(Cupom::class);
    }

    /**
     * Resolve (ou cria) o único carrinho aberto do Cliente. Em transação para
     * não correr com o índice único parcial sob requisições concorrentes.
     */
    public static function resolverAbertoPara(int $usuarioId): self
    {
        return DB::transaction(function () use ($usuarioId) {
            return static::query()->firstOrCreate(
                ['usuario_id' => $usuarioId, 'status' => 'aberto'],
            );
        });
    }
}
