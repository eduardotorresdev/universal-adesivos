<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Reserva/resultado do envio de uma campanha para um aparelho (#102, ADR 0023). */
class CampanhaEnvio extends Model
{
    protected $table = 'campanha_envios';

    protected $fillable = ['campanha_id', 'device_token_id', 'status', 'ticket_id', 'erro', 'recibo_em'];

    protected $casts = ['recibo_em' => 'datetime'];
}
