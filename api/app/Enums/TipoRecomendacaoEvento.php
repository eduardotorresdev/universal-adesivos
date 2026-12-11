<?php

namespace App\Enums;

enum TipoRecomendacaoEvento: string
{
    case Disparo = 'disparo';
    case Servida = 'servida';
    case Vista = 'vista';
    case Conversao = 'conversao';

    public function label(): string
    {
        return match ($this) {
            self::Disparo => 'Disparo',
            self::Servida => 'Servida',
            self::Vista => 'Vista',
            self::Conversao => 'Conversão',
        };
    }
}
