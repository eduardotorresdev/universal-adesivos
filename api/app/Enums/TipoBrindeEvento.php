<?php

namespace App\Enums;

/**
 * Topo do funil do Brinde (#95). Sem `conversao`: a conversão vem de
 * `brinde_resgates` na leitura de métricas (adendo ADR 0011), não de um evento próprio.
 */
enum TipoBrindeEvento: string
{
    case Disparo = 'disparo';
    case Servida = 'servida';
    case Vista = 'vista';

    public function label(): string
    {
        return match ($this) {
            self::Disparo => 'Disparo',
            self::Servida => 'Servida',
            self::Vista => 'Vista',
        };
    }
}
