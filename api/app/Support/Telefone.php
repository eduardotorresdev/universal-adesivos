<?php

namespace App\Support;

/**
 * Normalização de telefone para dedup/mensageria de Contato (ADR 0016 §2).
 * Chave canônica = só dígitos + DDI 55. Pura e testável em isolamento.
 */
class Telefone
{
    /**
     * Reduz um telefone cru (com parênteses, hífen, espaço, +55…) à sua chave
     * canônica: só dígitos, sempre com o DDI 55 na frente.
     *
     * Regra: tira tudo que não é dígito; se já vem com DDI (começa com 55 e é
     * longo o bastante para conter DDD+número, >=12 dígitos), mantém; senão
     * prefixa 55. Assim "(11) 98888-7777" e "+55 11 98888-7777" caem na mesma
     * chave 5511988887777.
     */
    public static function normalizar(?string $raw): string
    {
        $digitos = preg_replace('/\D+/', '', $raw ?? '');

        if ($digitos === '') {
            return '';
        }

        if (str_starts_with($digitos, '55') && strlen($digitos) >= 12) {
            return $digitos;
        }

        return '55'.$digitos;
    }
}
