<?php

namespace App\Models;

use App\Enums\TipoCupom;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cupom extends Model
{
    use SoftDeletes;

    protected $table = 'cupons';

    protected $fillable = [
        'codigo',
        'tipo',
        'valor',
        'ativo',
        'validade',
        'valor_minimo',
        'usos_por_cliente',
        'usos_totais',
    ];

    protected $casts = [
        'tipo' => TipoCupom::class,
        'valor' => 'decimal:2',
        'valor_minimo' => 'decimal:2',
        'ativo' => 'boolean',
        'validade' => 'date',
        'usos_por_cliente' => 'integer',
        'usos_totais' => 'integer',
    ];

    public function setCodigoAttribute($v): void
    {
        $this->attributes['codigo'] = strtoupper(preg_replace('/\s+/', '', (string) $v));
    }
}
