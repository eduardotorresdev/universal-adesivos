<?php

namespace App\Support;

/**
 * Nome curto para saudações ("Até logo, Máximo!"): primeiro nome, pulando pronomes
 * de tratamento ("Dr. Máximo Faro" → "Máximo"). Pura e testável em isolamento.
 */
class Nome
{
    private const TRATAMENTOS = ['dr', 'dra', 'sr', 'sra', 'srta', 'prof', 'profa'];

    public static function curto(?string $nome): string
    {
        $partes = preg_split('/\s+/', trim((string) $nome), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($partes as $parte) {
            if (! in_array(mb_strtolower(rtrim($parte, '.')), self::TRATAMENTOS, true)) {
                return $parte;
            }
        }

        return $partes[0] ?? '';
    }
}
