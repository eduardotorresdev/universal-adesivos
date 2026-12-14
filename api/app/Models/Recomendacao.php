<?php

namespace App\Models;

use App\Enums\GatilhoRecomendacao;
use App\Enums\PublicoBrinde;
use App\Models\Concerns\RestritoPorSegmento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Recomendacao extends Model
{
    use RestritoPorSegmento, SoftDeletes;

    protected $table = 'recomendacoes';

    protected $fillable = [
        'gatilho_tipo',
        'gatilho_produto_id',
        'gatilho_categoria_id',
        'produto_recomendado_id',
        'prioridade',
        'ativo',
        'publico',
        'validade',
        'segmento_id',
    ];

    protected $casts = [
        'gatilho_tipo' => GatilhoRecomendacao::class,
        'prioridade' => 'integer',
        'ativo' => 'boolean',
        'publico' => PublicoBrinde::class,
        'validade' => 'date:Y-m-d',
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

    /** Ligadas e dentro da validade (o dia da validade ainda vale, no fuso da loja), como o brinde. */
    public function scopeAtivas($query)
    {
        return $query->where('ativo', true)
            ->where(fn ($w) => $w->whereNull('validade')->orWhereDate('validade', '>=', today('America/Sao_Paulo')->toDateString()));
    }
}
