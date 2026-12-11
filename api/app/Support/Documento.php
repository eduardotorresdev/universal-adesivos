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
}
