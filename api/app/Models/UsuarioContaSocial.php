<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Conta social (ADR 0004): vínculo Cliente ↔ identidade num provedor. */
class UsuarioContaSocial extends Model
{
    protected $table = 'usuario_contas_sociais';

    protected $fillable = [
        'usuario_id',
        'provedor',
        'provedor_sub',
        'email_provedor',
    ];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
