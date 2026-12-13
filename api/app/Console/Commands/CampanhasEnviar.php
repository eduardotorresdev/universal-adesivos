<?php

namespace App\Console\Commands;

use App\Services\Campanha\EnvioDeCampanha;
use Illuminate\Console\Command;

/** Envia as campanhas reservadas (`enviando`) em lotes; roda a cada minuto pelo schedule (#102, ADR 0023). */
class CampanhasEnviar extends Command
{
    protected $signature = 'campanhas:enviar {--segundos=40 : Para sozinho depois disso; a próxima execução continua}';

    protected $description = 'Envia as notificações no app das campanhas reservadas para envio';

    public function handle(EnvioDeCampanha $envio): int
    {
        $envio->processar(microtime(true) + (int) $this->option('segundos'));

        return self::SUCCESS;
    }
}
