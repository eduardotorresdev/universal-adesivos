<?php

namespace App\Services\LoginSocial;

use App\Models\Usuario;
use App\Models\UsuarioContaSocial;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tokens da Apple para a diretriz 5.1.1(v) da App Store: a exclusão de conta revoga o
 * acesso do app à Apple ID. No login, o `authorization_code` (vale 5 min) é trocado por
 * um refresh token, guardado criptografado na Conta social; na exclusão, ele é revogado.
 * As duas chamadas exigem o `client_secret` assinado com a chave .p8 (config
 * `services.login_social.apple`); sem ela, só fica no log. Falha nunca bloqueia o
 * login nem a exclusão.
 */
class AppleTokens
{
    const URL = 'https://appleid.apple.com/auth';

    public function configurado(): bool
    {
        $c = config('services.login_social.apple');

        return filled($c['team_id'] ?? null) && filled($c['key_id'] ?? null) && filled($c['private_key'] ?? null);
    }

    public function guardarRefreshToken(Usuario $cliente, string $codigo): void
    {
        if (! $this->configurado()) {
            Log::info('Apple: sem chave .p8 configurada; refresh token não guardado', ['usuario_id' => $cliente->id]);

            return;
        }

        $conta = UsuarioContaSocial::where('usuario_id', $cliente->id)->where('provedor', 'apple')->first();
        // Já tem token: não põe a Apple de novo no caminho do login (o refresh token não expira).
        if (! $conta || $conta->getRawOriginal('refresh_token')) {
            return;
        }

        try {
            $resposta = Http::asForm()->timeout(5)->post(self::URL.'/token', [
                'client_id' => $this->clientId(),
                'client_secret' => $this->clientSecret(),
                'code' => $codigo,
                'grant_type' => 'authorization_code',
            ])->throw()->json();

            if (! empty($resposta['refresh_token'])) {
                $conta->forceFill(['refresh_token' => $resposta['refresh_token']])->save();
            }
        } catch (Throwable $e) {
            Log::warning('Apple: falha ao trocar o authorization_code', ['usuario_id' => $cliente->id, 'erro' => get_class($e)]);
        }
    }

    public function revogar(int $usuarioId, ?string $refreshToken): void
    {
        if (! $refreshToken || ! $this->configurado()) {
            Log::warning('Apple: conta excluída sem revogar o token na Apple', [
                'usuario_id' => $usuarioId,
                'motivo' => $refreshToken ? 'sem chave .p8 configurada' : 'sem refresh token guardado',
            ]);

            return;
        }

        try {
            Http::asForm()->timeout(5)->post(self::URL.'/revoke', [
                'client_id' => $this->clientId(),
                'client_secret' => $this->clientSecret(),
                'token' => $refreshToken,
                'token_type_hint' => 'refresh_token',
            ])->throw();
        } catch (Throwable $e) {
            Log::error('Apple: falha ao revogar o token na exclusão de conta', ['usuario_id' => $usuarioId, 'erro' => get_class($e)]);
        }
    }

    private function clientId(): string
    {
        return config('services.login_social.apple.client_ids')[0];
    }

    /** JWT ES256 de vida curta exigido pela Apple como `client_secret`. */
    private function clientSecret(): string
    {
        $c = config('services.login_social.apple');

        return JWT::encode([
            'iss' => $c['team_id'],
            'iat' => time(),
            'exp' => time() + 300,
            'aud' => 'https://appleid.apple.com',
            'sub' => $this->clientId(),
        ], $c['private_key'], 'ES256', $c['key_id']);
    }
}
