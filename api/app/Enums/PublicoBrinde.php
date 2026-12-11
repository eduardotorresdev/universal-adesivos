<?php

namespace App\Enums;

enum PublicoBrinde: string
{
    case Convidado = 'convidado';
    case Logado = 'logado';
    case Ambos = 'ambos';

    public function label(): string
    {
        return match ($this) {
            self::Convidado => 'Convidado',
            self::Logado => 'Logado',
            self::Ambos => 'Ambos',
        };
    }
}
