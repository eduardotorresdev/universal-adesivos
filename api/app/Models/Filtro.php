<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Filtro extends Model
{
    protected $fillable = [
        'slug',
        'label',
        'tipo',
        'parent_id',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeAtivo($query)
    {
        return $query->where('is_active', true);
    }

    public function Parent()
    {
        return $this->belongsTo(Filtro::class, 'parent_id');
    }

    public function Children()
    {
        return $this->hasMany(Filtro::class, 'parent_id');
    }

    public function Opcoes()
    {
        return $this->hasMany(FiltroOpcao::class);
    }
}
