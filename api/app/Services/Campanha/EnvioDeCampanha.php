<?php

namespace App\Services\Campanha;

use App\Enums\StatusCampanha;
use App\Models\Campanha;
use App\Models\CampanhaEnvio;
use App\Models\DeviceToken;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Envio das campanhas `enviando` pelo comando `campanhas:enviar` (#102, ADR 0023).
 * Cada aparelho é reservado em `campanha_envios` ANTES da chamada à Expo: no máximo uma vez.
 */
class EnvioDeCampanha
{
    /** Sem progresso por esse tempo (Expo fora), a campanha desiste. */
    public const MINUTOS_SEM_PROGRESSO = 30;

    public function __construct(private ExpoPush $expo)
    {
    }

    /** Processa as campanhas em envio até `$ate` (microtime). */
    public function processar(float $ate): void
    {
        foreach (Campanha::where('status', StatusCampanha::Enviando->value)->orderBy('id')->get() as $campanha) {
            if (microtime(true) >= $ate || ! $this->enviar($campanha, $ate)) {
                return;
            }
        }
    }

    /** Lotes de até 100 até acabar o público ou o tempo. false = Expo indisponível, encerra a execução. */
    public function enviar(Campanha $campanha, float $ate): bool
    {
        while (microtime(true) < $ate) {
            if ($campanha->updated_at->lt(now()->subMinutes(self::MINUTOS_SEM_PROGRESSO))) {
                $this->concluir($campanha, StatusCampanha::Falhou);

                return true;
            }

            $lote = CampanhaPublico::query($campanha)
                ->whereNotExists(fn ($q) => $q->from('campanha_envios')
                    ->whereColumn('campanha_envios.device_token_id', 'device_tokens.id')
                    ->where('campanha_envios.campanha_id', $campanha->id))
                ->orderBy('device_tokens.id')
                ->limit(ExpoPush::MAX_POR_REQUISICAO)
                ->get();

            if ($lote->isEmpty()) {
                $this->concluir($campanha, StatusCampanha::Enviada);

                return true;
            }

            $agora = now();
            CampanhaEnvio::insertOrIgnore($lote->map(fn ($token) => [
                'campanha_id' => $campanha->id,
                'device_token_id' => $token->id,
                'status' => 'pendente',
                'created_at' => $agora,
                'updated_at' => $agora,
            ])->all());

            try {
                $tickets = $this->expo->enviar($lote->map(fn ($token) => $this->mensagem($campanha, $token->token))->all());
            } catch (ExpoIndisponivel $e) {
                $reservas = CampanhaEnvio::where('campanha_id', $campanha->id)
                    ->whereIn('device_token_id', $lote->pluck('id'))
                    ->where('status', 'pendente');
                Log::warning('Campanha: a Expo não devolveu tickets', ['campanha_id' => $campanha->id, 'tipo' => $e->tipo, 'erro' => $e->getMessage()]);

                if ($e->tipo === ExpoIndisponivel::TENTAR_DE_NOVO) {
                    // A Expo recusou (429/500/502/503): nada foi aceito, a próxima execução tenta de novo.
                    $reservas->delete();

                    return false;
                }

                // Timeout/504 podem ter sido aceitos: o lote conta como erro, nunca é reenviado.
                $reservas->update(['status' => 'erro', 'erro' => mb_substr($e->getMessage(), 0, 255)]);

                if ($e->tipo === ExpoIndisponivel::DEFINITIVO) {
                    $this->concluir($campanha, StatusCampanha::Falhou);

                    return true;
                }

                return false;
            }

            foreach ($lote->values() as $i => $token) {
                $resultado = self::tratarTicket($token, $tickets[$i] ?? null);
                CampanhaEnvio::where('campanha_id', $campanha->id)
                    ->where('device_token_id', $token->id)
                    ->update($resultado['ok']
                        ? ['status' => 'ok', 'ticket_id' => $resultado['ticket_id']]
                        : ['status' => 'erro', 'erro' => $resultado['erro']]);
                $resultado['apagar'] && $token->delete();
            }

            $campanha->touch();
        }

        return true;
    }

    /**
     * Envio de teste: na hora, só para os aparelhos dados, sem reservar nem mudar a campanha.
     *
     * @throws ExpoIndisponivel
     */
    public function testar(Campanha $campanha, Collection $tokens): array
    {
        $aceitos = 0;
        foreach ($tokens->chunk(ExpoPush::MAX_POR_REQUISICAO) as $lote) {
            $lote = $lote->values();
            $tickets = $this->expo->enviar($lote->map(fn ($t) => $this->mensagem($campanha, $t->token))->all());
            foreach ($lote as $i => $token) {
                $resultado = self::tratarTicket($token, $tickets[$i] ?? null);
                $aceitos += $resultado['ok'] ? 1 : 0;
                $resultado['apagar'] && $token->delete();
            }
        }

        return ['aparelhos' => $tokens->count(), 'aceitos' => $aceitos, 'erros' => $tokens->count() - $aceitos];
    }

    /** Ticket → resultado; `apagar` quando a Expo diz que o aparelho não existe mais. */
    public static function tratarTicket(DeviceToken $token, ?array $ticket): array
    {
        if (($ticket['status'] ?? null) === 'ok' && ! empty($ticket['id'])) {
            return ['ok' => true, 'ticket_id' => $ticket['id'], 'apagar' => false];
        }

        return [
            'ok' => false,
            'erro' => mb_substr($ticket['details']['error'] ?? $ticket['message'] ?? 'Erro desconhecido da Expo', 0, 255),
            'apagar' => ExpoPush::naoRegistrado($ticket),
        ];
    }

    public function mensagem(Campanha $campanha, string $token): array
    {
        return [
            'to' => $token,
            'title' => $campanha->titulo,
            'body' => $campanha->corpo,
            'sound' => 'default',
            'data' => [
                'campanha_id' => $campanha->id,
                'url' => $campanha->link_produto ?: $campanha->link_promocao,
            ],
        ];
    }

    /** Contadores saem de `campanha_envios`; `pendente` que sobrou (processo morto no meio) conta como erro. */
    private function concluir(Campanha $campanha, StatusCampanha $status): void
    {
        $porStatus = CampanhaEnvio::where('campanha_id', $campanha->id)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $campanha->update([
            'status' => $status->value,
            'enviada_em' => $status === StatusCampanha::Enviada ? now() : null,
            'envio_total' => $porStatus->sum(),
            'envio_aceitos' => (int) ($porStatus['ok'] ?? 0),
            'envio_erros' => (int) (($porStatus['erro'] ?? 0) + ($porStatus['pendente'] ?? 0)),
        ]);
    }
}
