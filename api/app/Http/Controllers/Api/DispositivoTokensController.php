<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DispositivoTokenRequest;
use App\Models\Consentimento;
use App\Models\DeviceToken;
use App\Models\Usuario;
use App\Services\Campanha\CampanhaPublico;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Registro do device token do canal "notificação no app" (ADR 0017).
 *
 * Público com auth opcional (`$request->user('sanctum')`): o token pode chegar
 * antes do login (usuario_id null) e ser reassociado ao Cliente quando o mesmo
 * token chega autenticado. É um upsert idempotente pela coluna `token` (UNIQUE)
 * — um aparelho é sempre a mesma linha, nunca duplica.
 */
class DispositivoTokensController extends Controller
{
    public function store(DispositivoTokenRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $usuario = $request->user('sanctum');

        // firstOrNew (não updateOrCreate) para preservar o usuario_id de um token
        // já associado quando ele reaparece sem sessão — a associação nunca regride
        // para null; só avança quando chega autenticado.
        $deviceToken = DeviceToken::firstOrNew(['token' => $dados['token']]);
        $wasNew = ! $deviceToken->exists;
        $this->aplicarAssociacao($deviceToken, $dados['plataforma'], $usuario);

        try {
            $deviceToken->save();
        } catch (QueryException $e) {
            // check-then-write: dois POSTs concorrentes do MESMO token novo podem
            // ambos ver a linha ausente; o segundo INSERT bate na UNIQUE. Reconverge
            // relendo a linha vencedora e reaplicando a mesma associação (idempotente).
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            $deviceToken = DeviceToken::where('token', $dados['token'])->firstOrFail();
            $wasNew = false;
            $this->aplicarAssociacao($deviceToken, $dados['plataforma'], $usuario);
            $deviceToken->save();
        }

        if (array_key_exists('ofertas', $dados)) {
            $this->gravarAceite($deviceToken, (bool) $dados['ofertas'], $usuario);
        }

        return response()->json([
            'data' => [
                'id' => $deviceToken->id,
                'usuario_id' => $deviceToken->usuario_id,
                'plataforma' => $deviceToken->plataforma,
                // Se este aparelho recebe campanha: aceite gravado e sem opt-out da conta.
                'ofertas' => CampanhaPublico::recebeOfertas($deviceToken->id),
            ],
        ], $wasNew ? 201 : 200);
    }

    /**
     * Grava a plataforma e associa ao usuário só quando há sessão — a associação
     * nunca regride para null; só avança quando o token chega autenticado.
     */
    private function aplicarAssociacao(DeviceToken $deviceToken, string $plataforma, ?Usuario $usuario): void
    {
        $deviceToken->plataforma = $plataforma;

        if ($usuario) {
            // O aceite é de quem ligou: outra conta no mesmo aparelho começa desligada. Visitante que entra mantém.
            if ($deviceToken->usuario_id && $deviceToken->usuario_id !== $usuario->id) {
                $deviceToken->aceite_ofertas_em = null;
            }

            $deviceToken->usuario_id = $usuario->id;
        }
    }

    /**
     * Aceite do aparelho e, com Cliente associado, a trilha de consentimento. Sem sessão o registro vai
     * para o dono do aparelho (com origem própria): senão um opt-out antigo dele anularia o interruptor.
     */
    private function gravarAceite(DeviceToken $deviceToken, bool $aceita, ?Usuario $usuario): void
    {
        DB::transaction(function () use ($deviceToken, $aceita, $usuario) {
            $deviceToken->update(['aceite_ofertas_em' => $aceita ? ($deviceToken->aceite_ofertas_em ?? now()) : null]);

            if ($deviceToken->usuario_id) {
                Consentimento::create([
                    'usuario_id' => $deviceToken->usuario_id,
                    'canal' => 'notificacoes',
                    'acao' => $aceita ? 'optin' : 'optout',
                    'origem' => $usuario ? 'app' : 'app-sem-login',
                ]);
            }
        });
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // 23000 (SQLSTATE integrity constraint) cobre MySQL 1062 e SQLite 19.
        return (string) ($e->getCode()) === '23000';
    }
}
