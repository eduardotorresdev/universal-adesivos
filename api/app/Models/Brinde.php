<?php

namespace App\Models;

use App\Enums\CondicaoBrinde;
use App\Enums\PublicoBrinde;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Brinde extends Model
{
    use SoftDeletes;

    protected $table = 'brindes';

    protected $fillable = [
        'nome',
        'condicao_tipo',
        'condicao_valor',
        'condicao_categoria_id',
        'condicao_produto_id',
        'condicao_quantidade',
        'brinde_produto_id',
        'brinde_quantidade',
        'publico',
        'limite_total',
        'limite_por_cliente',
        'prioridade',
        'ativo',
        'validade',
    ];

    protected $casts = [
        'condicao_tipo' => CondicaoBrinde::class,
        'publico' => PublicoBrinde::class,
        'condicao_valor' => 'decimal:2',
        'condicao_quantidade' => 'integer',
        'brinde_quantidade' => 'integer',
        'limite_total' => 'integer',
        'limite_por_cliente' => 'integer',
        'prioridade' => 'integer',
        'ativo' => 'boolean',
        'validade' => 'date',
    ];

    public function categoriaGatilho()
    {
        return $this->belongsTo(Categoria::class, 'condicao_categoria_id');
    }

    public function produtoGatilho()
    {
        return $this->belongsTo(Produto::class, 'condicao_produto_id');
    }

    public function produtoBrinde()
    {
        return $this->belongsTo(Produto::class, 'brinde_produto_id');
    }

    public function scopeDisponiveis($query)
    {
        return $query->where('ativo', true)
            ->where(fn ($w) => $w->whereNull('validade')->orWhereDate('validade', '>=', today('America/Sao_Paulo')->toDateString()));
    }
}
