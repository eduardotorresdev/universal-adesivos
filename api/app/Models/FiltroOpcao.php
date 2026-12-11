<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FiltroOpcao extends Model
{
    protected $table = 'filtro_opcoes';

    protected $fillable = [
        'filtro_id',
        'parent_id',
        'slug',
        'label',
        'valor',
        'ano_inicio',
        'ano_fim',
        'sort_order',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'ano_inicio' => 'integer',
        'ano_fim' => 'integer',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    public function scopeAtiva($query)
    {
        return $query->where('is_active', true);
    }

    public function Filtro()
    {
        return $this->belongsTo(Filtro::class);
    }

    public function Parent()
    {
        return $this->belongsTo(FiltroOpcao::class, 'parent_id');
    }

    public function Children()
    {
        return $this->hasMany(FiltroOpcao::class, 'parent_id');
    }

    public function Produtos()
    {
        return $this->belongsToMany(Produto::class, 'produto_filtro_opcoes');
    }
}
