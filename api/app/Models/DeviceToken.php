<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Device token de notificação no app (ADR 0017): o alcance do canal
 * "notificação no app" é ter um token válido registrado. Pode existir sem
 * usuário (registrado pré-login) e ser reassociado no login.
 */
class DeviceToken extends Model
{
    protected $fillable = [
        'usuario_id', 'token', 'plataforma', 'aceite_ofertas_em',
    ];

    protected $casts = ['aceite_ofertas_em' => 'datetime', 'usuario_id' => 'integer'];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
