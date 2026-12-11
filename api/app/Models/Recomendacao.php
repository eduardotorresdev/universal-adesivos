<?php

namespace App\Models;

use App\Enums\GatilhoRecomendacao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Recomendacao extends Model
{
    use SoftDeletes;

    protected $table = 'recomendacoes';

    protected $fillable = [
        'gatilho_tipo',
        'gatilho_produto_id',
        'gatilho_categoria_id',
        'produto_recomendado_id',
        'prioridade',
        'ativo',
    ];

    protected $casts = [
        'gatilho_tipo' => GatilhoRecomendacao::class,
        'prioridade' => 'integer',
        'ativo' => 'boolean',
    ];

    public function produtoGatilho()
    {
        return $this->belongsTo(Produto::class, 'gatilho_produto_id');
    }

    public function categoriaGatilho()
    {
        return $this->belongsTo(Categoria::class, 'gatilho_categoria_id');
    }

    public function produtoRecomendado()
    {
        return $this->belongsTo(Produto::class, 'produto_recomendado_id');
    }

    public function scopeAtivas($query)
    {
        return $query->where('ativo', true);
    }
}
