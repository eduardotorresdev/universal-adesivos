<?php

namespace App\Models\Traits;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Cada login (aparelho/navegador) marca seu par access/refresh com a ability `sessao:<uuid>`,
 * para logout e refresh só mexerem nos tokens daquele aparelho (#10).
 */
trait SessoesPorAparelho
{
    public static function novaSessao(): string
    {
        return 'sessao:'.Str::uuid();
    }

    public static function sessaoDoToken($token): ?string
    {
        return collect(is_array($token?->abilities) ? $token->abilities : [])
            ->first(fn ($ability) => str_starts_with($ability, 'sessao:'));
    }

    public function tokensDaSessao(string $sessao): Collection
    {
        // shortcut: filtra em PHP (abilities é texto JSON; poucos tokens por usuário), trocar por query se crescer.
        return $this->tokens()->get()->filter(fn ($token) => in_array($sessao, $token->abilities ?? [], true));
    }

    /** Logout: a sessão do token; token sem marca (anterior ao #10) cai sozinho. */
    public function encerrarSessao($token): void
    {
        if ($sessao = self::sessaoDoToken($token)) {
            $this->tokensDaSessao($sessao)->each->delete();
        }

        $token?->delete();
    }

    /** Troca o access da sessão do refresh por um novo; refresh sem marca ganha uma aqui. */
    public function renovarAcesso($refreshToken, int $ttlHoras): string
    {
        if (! $sessao = self::sessaoDoToken($refreshToken)) {
            $sessao = self::novaSessao();
            $refreshToken->forceFill(['abilities' => ['*', $sessao]])->save();
        }

        $this->tokensDaSessao($sessao)->where('name', 'access')->each->delete();

        return $this->createToken('access', ['*', $sessao], Carbon::now()->addHours($ttlHoras))->plainTextToken;
    }
}
