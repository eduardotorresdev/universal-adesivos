<?php

namespace App\Models;

use App\Enums\TipoRecomendacaoEvento;
use Illuminate\Database\Eloquent\Model;

class RecomendacaoEvento extends Model
{
    protected $table = 'recomendacao_eventos';

    const UPDATED_AT = null;

    protected $fillable = [
        'tipo',
        'recomendacao_id',
        'produto_recomendado_id',
        'usuario_id',
        'device_id',
        'carrinho_id',
    ];

    protected $casts = [
        'tipo' => TipoRecomendacaoEvento::class,
    ];

    public function recomendacao()
    {
        return $this->belongsTo(Recomendacao::class);
    }
}
