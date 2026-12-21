<?php

namespace App\Services\LoginSocial;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifica o ID token de um provedor de identidade (ADR 0005): assinatura contra o
 * JWKS do provedor, `iss`, `aud` (só os nossos client ids — um token emitido para
 * outro app é rejeitado, o que o `userFromToken` do Socialite não garante), `exp` e
 * `email_verified`. Genérico por provedor: o Apple entra só com config.
 */
class VerificadorIdToken
{
    /** Folga de relógio aceita em `exp`/`iat`/`nbf`, em segundos. */
    const LEEWAY = 60;

    /**
     * @return array{sub: string, email: string} `email` vazio quando o provedor não o manda (Apple)
     *
     * @throws IdTokenInvalido
     */
    public function verificar(string $provedor, string $idToken): array
    {
        $config = config("services.login_social.{$provedor}");

        if (! $config || empty($config['client_ids'])) {
            throw new IdTokenInvalido("Provedor não configurado: {$provedor}");
        }

        try {
            $claims = $this->decodificar($config, $idToken);
        } catch (IdTokenInvalido $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new IdTokenInvalido($e->getMessage(), 0, $e);
        }

        if (! in_array($claims->iss ?? null, $config['issuers'], true)) {
            throw new IdTokenInvalido('iss inválido');
        }

        $aud = (array) ($claims->aud ?? []);
        if (! array_intersect($aud, $config['client_ids'])) {
            throw new IdTokenInvalido('aud inválido');
        }

        if (empty($claims->sub)) {
            throw new IdTokenInvalido('Token sem sub');
        }

        // Sem e-mail o token só serve para entrar pela Conta social (casada pelo sub).
        $verificado = $claims->email_verified ?? false;
        if (! empty($claims->email) && $verificado !== true && $verificado !== 'true') {
            throw new IdTokenInvalido('E-mail não verificado no provedor');
        }

        return [
            'sub' => (string) $claims->sub,
            'email' => mb_strtolower(trim((string) ($claims->email ?? ''))),
            // Só o Google manda o nome no token (a Apple manda ao app, na 1ª autorização): pré-preenche o cadastro.
            'nome' => trim((string) ($claims->name ?? '')),
        ];
    }

    private function decodificar(array $config, string $idToken): object
    {
        JWT::$leeway = self::LEEWAY;

        try {
            return JWT::decode($idToken, JWK::parseKeySet($this->jwks($config['jwks_url'])));
        } catch (\UnexpectedValueException $e) {
            // `kid` desconhecido: o provedor pode ter rotacionado as chaves antes de o
            // cache expirar. Busca de novo uma vez.
            if (! str_contains($e->getMessage(), '"kid" invalid')) {
                throw $e;
            }

            return JWT::decode($idToken, JWK::parseKeySet($this->jwks($config['jwks_url'], true)));
        }
    }

    private function jwks(string $url, bool $renovar = false): array
    {
        $chave = 'login_social:jwks:'.md5($url);

        if (! $renovar && ($jwks = Cache::get($chave))) {
            return $jwks;
        }

        $resposta = Http::timeout(10)->get($url)->throw();
        $jwks = $resposta->json();

        if (! is_array($jwks) || empty($jwks['keys'])) {
            throw new IdTokenInvalido('JWKS inválido');
        }

        preg_match('/max-age=(\d+)/', (string) $resposta->header('Cache-Control'), $m);
        Cache::put($chave, $jwks, max(60, (int) ($m[1] ?? 3600)));

        return $jwks;
    }
}
