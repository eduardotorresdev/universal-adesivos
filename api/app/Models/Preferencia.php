<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Resposta do onboarding do app (tipos de produto de interesse + opt-in de WhatsApp).
 * Append-only: cada resposta é uma linha nova; a atual é a mais recente por
 * usuário (ou por aparelho, para o convidado).
 */
class Preferencia extends Model
{
    const UPDATED_AT = null;

    protected $table = 'preferencias';

    protected $fillable = [
        'usuario_id',
        'dispositivo_id',
        'categoria_ids',
        'interesses',
        'optin_whatsapp',
        'origem',
    ];

    protected $casts = [
        'categoria_ids' => 'array',
        'interesses' => 'array',
        'optin_whatsapp' => 'boolean',
    ];

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }
}
