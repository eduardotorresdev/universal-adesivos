<?php

namespace App\Services\Campanha;

use RuntimeException;

/**
 * A Expo não devolveu tickets para o lote (ADR 0023). O tipo diz o que fazer com as reservas:
 * - TENTAR_DE_NOVO (429, 500, 502, 503): a Expo recusou, nada foi aceito; solta as reservas.
 * - INCERTO (timeout, falha de conexão, 504): pode ter sido aceito; o lote conta como erro.
 * - DEFINITIVO (demais 4xx): repetir não adianta; a campanha falha na hora.
 */
class ExpoIndisponivel extends RuntimeException
{
    public const TENTAR_DE_NOVO = 'tentar_de_novo';

    public const INCERTO = 'incerto';

    public const DEFINITIVO = 'definitivo';

    public function __construct(string $mensagem, public readonly string $tipo, ?\Throwable $anterior = null)
    {
        parent::__construct($mensagem, 0, $anterior);
    }

    public static function daResposta(int $status, string $mensagem): self
    {
        $tipo = match (true) {
            in_array($status, [429, 500, 502, 503], true) => self::TENTAR_DE_NOVO,
            $status >= 400 && $status < 500 => self::DEFINITIVO,
            default => self::INCERTO, // 504, 2xx sem tickets etc.
        };

        return new self($mensagem, $tipo);
    }
}
