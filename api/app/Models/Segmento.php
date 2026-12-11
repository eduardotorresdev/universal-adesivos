<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Segmento extends Model
{
    use SoftDeletes;

    protected $table = 'segmentos';

    protected $fillable = [
        'nome',
        'ativo',
    ];

    protected $casts = [
        'ativo' => 'boolean',
    ];

    /**
     * Roster do Segmento: só Clientes (Usuario tipo_id=2). O tipo é
     * garantido na escrita (SegmentosController@addCliente), não pela relação.
     */
    public function clientes()
    {
        return $this->belongsToMany(Usuario::class, 'segmento_usuario', 'segmento_id', 'usuario_id')
            ->withTimestamps();
    }

    /** Nós inteiros (qualquer grupo; vale aos descendentes, ADR 0022) exclusivos deste segmento — ver `categoria_segmento`. */
    public function categorias()
    {
        return $this->belongsToMany(Categoria::class, 'categoria_segmento', 'segmento_id', 'categoria_id')
            ->withoutGlobalScope('grupo')->withTimestamps();
    }

    public function produtos()
    {
        return $this->belongsToMany(Produto::class, 'produto_segmento', 'segmento_id', 'produto_id')
            ->withPivot('origem')->withTimestamps();
    }
}
