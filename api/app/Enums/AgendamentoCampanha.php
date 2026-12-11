<?php

namespace App\Enums;

enum AgendamentoCampanha: string
{
    case Pontual = 'pontual';
    case Recorrente = 'recorrente';

    public function label(): string
    {
        return match ($this) {
            self::Pontual => 'Envio único',
            self::Recorrente => 'Recorrente',
        };
    }
}
