<?php

namespace App\Enums;

use App\Models\Usuario;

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

    /** Os públicos que alcançam esta identidade: logado vê logado+ambos, convidado vê convidado+ambos. */
    public static function para(?Usuario $usuario): array
    {
        return $usuario
            ? [self::Logado->value, self::Ambos->value]
            : [self::Convidado->value, self::Ambos->value];
    }
}
