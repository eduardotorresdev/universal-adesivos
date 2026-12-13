<?php

namespace App\Services\Campanha;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Expo Push API por HTTP, sem SDK (#102, ADR 0023). A Expo entrega por FCM/APNs.
 * https://docs.expo.dev/push-notifications/sending-notifications/
 */
class ExpoPush
{
    public const URL = 'https://exp.host/--/api/v2/push';

    public const MAX_POR_REQUISICAO = 100;

    /**
     * Envia até 100 mensagens (`to` = token Expo). Devolve os tickets na mesma ordem das mensagens.
     *
     * @throws ExpoIndisponivel quando a Expo não devolveu os tickets do lote
     */
    public function enviar(array $mensagens): array
    {
        $resposta = $this->post('/send', $mensagens);
        $erro = $resposta->json('errors.0');

        // Tokens de projetos Expo diferentes no mesmo lote: reenvia cada grupo uma vez.
        // Grupo que falhar vira erro (não lança): os grupos já aceitos não podem ser reenviados.
        if (($erro['code'] ?? null) === 'PUSH_TOO_MANY_EXPERIENCE_IDS' && is_array($erro['details'] ?? null)) {
            $porToken = [];
            foreach ($erro['details'] as $tokens) {
                $grupo = array_values(array_filter($mensagens, fn ($m) => in_array($m['to'], (array) $tokens, true)));
                if (! $grupo) {
                    continue;
                }
                try {
                    $tickets = $this->tickets($this->post('/send', $grupo), count($grupo));
                } catch (ExpoIndisponivel $e) {
                    $tickets = array_fill(0, count($grupo), ['status' => 'error', 'message' => 'Serviço de notificações indisponível']);
                }
                foreach ($grupo as $i => $m) {
                    $porToken[$m['to']] = $tickets[$i];
                }
            }

            return array_map(fn ($m) => $porToken[$m['to']] ?? self::semTicket(), $mensagens);
        }

        return $this->tickets($resposta, count($mensagens));
    }

    /**
     * Recibos de até 1000 tickets: [ticket_id => recibo]. Ticket ainda sem recibo não vem.
     *
     * @throws ExpoIndisponivel
     */
    public function recibos(array $ticketIds): array
    {
        $resposta = $this->post('/getReceipts', ['ids' => array_values($ticketIds)]);
        if ($resposta->failed() || ! is_array($resposta->json('data'))) {
            throw ExpoIndisponivel::daResposta($resposta->status(), 'Expo recusou getReceipts: HTTP '.$resposta->status());
        }

        return $resposta->json('data');
    }

    public static function naoRegistrado(?array $resultado): bool
    {
        return ($resultado['details']['error'] ?? null) === 'DeviceNotRegistered';
    }

    private function tickets($resposta, int $esperados): array
    {
        $tickets = $resposta->json('data');
        if ($resposta->failed() || ! is_array($tickets)) {
            throw ExpoIndisponivel::daResposta($resposta->status(), 'Expo recusou o lote: HTTP '.$resposta->status().' '.($resposta->json('errors.0.code') ?? ''));
        }

        return array_map(fn ($i) => $tickets[$i] ?? self::semTicket(), range(0, $esperados - 1));
    }

    private static function semTicket(): array
    {
        return ['status' => 'error', 'message' => 'A Expo não devolveu ticket para este aparelho'];
    }

    private function post(string $rota, array $corpo)
    {
        try {
            return $this->http()->post(self::URL.$rota, $corpo);
        } catch (ConnectionException $e) {
            throw new ExpoIndisponivel('Sem conexão com a Expo: '.$e->getMessage(), ExpoIndisponivel::INCERTO, $e);
        }
    }

    private function http(): PendingRequest
    {
        $http = Http::timeout(15)->acceptJson()->asJson();
        $token = config('services.expo.access_token');

        // Só com a "segurança reforçada" ligada no projeto Expo; hoje está desligada.
        return $token ? $http->withToken($token) : $http;
    }
}
