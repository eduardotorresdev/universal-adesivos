<?php

namespace App\Models;

use App\Enums\TipoBrindeEvento;
use Illuminate\Database\Eloquent\Model;

class BrindeEvento extends Model
{
    protected $table = 'brinde_eventos';

    const UPDATED_AT = null;

    protected $fillable = [
        'tipo',
        'brinde_id',
        'produto_brinde_id',
        'usuario_id',
        'device_id',
        'carrinho_id',
    ];

    protected $casts = [
        'tipo' => TipoBrindeEvento::class,
    ];

    public function brinde()
    {
        return $this->belongsTo(Brinde::class);
    }
}
