<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarrinhoItem extends Model
{
    protected $table = 'carrinho_itens';

    protected $fillable = [
        'carrinho_id',
        'produto_id',
        'quantidade_produto_id',
        'quantidade',
        'quantidade_embalagem',
        'quantidade_tipo_id',
        'variacoes',
    ];

    protected $casts = [
        'variacoes' => 'array',
    ];

    public function Carrinho()
    {
        return $this->belongsTo(Carrinho::class);
    }

    public function Produto()
    {
        return $this->belongsTo(Produto::class);
    }

    public function QuantidadeProduto()
    {
        return $this->belongsTo(QuantidadeProduto::class);
    }
}
