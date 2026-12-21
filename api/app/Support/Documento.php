<?php

namespace App\Support;

/**
 * Máscara de CPF/CNPJ para exibição. O banco guarda o documento como o cliente
 * digitou (com ou sem pontuação); aqui só se formata o que tem tamanho de CPF
 * (11) ou CNPJ (14) — qualquer outra coisa volta como veio, sem inventar máscara.
 * Espelha `formatCpfCnpj` do CMS (resources/cms/utils/documento.ts).
 */
class Documento
{
    public static function formatar(?string $raw): string
    {
        $raw = trim($raw ?? '');
        $d = preg_replace('/\D+/', '', $raw);

        return match (strlen($d)) {
            11 => preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d),
            14 => preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d),
            default => $raw,
        };
    }

    /** CPF (11 dígitos) ou CNPJ (14) com os dígitos verificadores certos; repetições (000…, 111…) não valem. */
    public static function valido(?string $raw): bool
    {
        $d = preg_replace('/\D+/', '', $raw ?? '');
        if (! in_array(strlen($d), [11, 14], true) || preg_match('/^(\d)\1+$/', $d)) {
            return false;
        }
        $digito = function (string $base, array $pesos): int {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += (int) $base[$i] * $peso;
            }
            $resto = $soma % 11;

            return $resto < 2 ? 0 : 11 - $resto;
        };
        if (strlen($d) === 11) {
            $d1 = $digito($d, range(10, 2));
            $d2 = $digito($d, range(11, 2));
        } else {
            $d1 = $digito($d, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
            $d2 = $digito($d, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        }

        return substr($d, -2) === $d1.$d2;
    }
}
