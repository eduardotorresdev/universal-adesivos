<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lead da autoinscrição de testadores do app (/novo-app, POST /api/testadores).
 * O e-mail é a conta Google do celular: é ele que precisa entrar no Google Group
 * que libera a faixa de teste fechado na Play Console.
 */
class Testador extends Model
{
    protected $table = 'testadores';

    protected $fillable = [
        'nome',
        'email',
        'whatsapp',
        'plataforma',
        'consentimento_em',
        'origem',
        'utm_source',
        'utm_medium',
        'utm_campaign',
    ];

    protected $casts = [
        'consentimento_em' => 'datetime',
    ];
}
