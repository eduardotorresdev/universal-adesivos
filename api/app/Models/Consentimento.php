<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Consentimento append-only (ADR 0016 §5): cada linha é um evento imutável de
 * opt-in/opt-out de marketing. O estado atual de um canal é a última linha por
 * (usuario_id, canal). Sem `updated_at` — a linha nunca muda; revogar é gravar
 * outra linha (`optout`).
 */
class Consentimento extends Model
{
    /** Append-only: só `created_at` é gerenciado, nunca `updated_at`. */
    const UPDATED_AT = null;

    protected $table = 'consentimentos';

    protected $fillable = [
        'usuario_id',
        'canal',
        'acao',
        'origem',
    ];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
