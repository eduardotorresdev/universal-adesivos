<?php

namespace App\Console\Commands;

use App\Models\CampanhaEnvio;
use App\Models\DeviceToken;
use App\Services\Campanha\ExpoIndisponivel;
use App\Services\Campanha\ExpoPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Confere os recibos da Expo dos envios aceitos e apaga os tokens DeviceNotRegistered (#102, ADR 0023).
 * Os contadores da campanha não mudam: são "aceitos pela Expo".
 */
class CampanhasRecibos extends Command
{
    protected $signature = 'campanhas:recibos';

    protected $description = 'Confere os recibos da Expo e apaga os aparelhos que não existem mais';

    public function handle(ExpoPush $expo): int
    {
        CampanhaEnvio::where('status', 'ok')
            ->whereNull('recibo_em')
            ->whereNotNull('ticket_id')
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes(15)])
            ->orderBy('id')
            ->chunkById(300, function ($envios) use ($expo) {
                try {
                    $recibos = $expo->recibos($envios->pluck('ticket_id')->all());
                } catch (ExpoIndisponivel $e) {
                    $this->warn($e->getMessage());

                    return false;
                }

                foreach ($envios as $envio) {
                    $recibo = $recibos[$envio->ticket_id] ?? null;
                    if (! $recibo) {
                        continue; // a Expo ainda não tem o recibo: tenta na próxima
                    }
                    if (ExpoPush::naoRegistrado($recibo)) {
                        DeviceToken::whereKey($envio->device_token_id)->delete();
                    }
                    $erro = ($recibo['status'] ?? null) === 'error'
                        ? mb_substr($recibo['details']['error'] ?? $recibo['message'] ?? 'erro', 0, 255)
                        : null;
                    // InvalidCredentials/MismatchSenderId = FCM/APNs mal configurado: nada chega, mesmo "aceito".
                    if ($erro && $erro !== 'DeviceNotRegistered') {
                        Log::warning('Campanha: recibo da Expo com erro', ['campanha_id' => $envio->campanha_id, 'erro' => $erro]);
                    }
                    $envio->update(['recibo_em' => now(), 'erro' => $erro]);
                }
            });

        return self::SUCCESS;
    }
}
