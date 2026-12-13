<?php

namespace App\Enums;

enum StatusCampanha: string
{
    case Rascunho = 'rascunho';
    case Enviando = 'enviando';
    case Enviada = 'enviada';
    case Falhou = 'falhou';

    public function label(): string
    {
        return match ($this) {
            self::Rascunho => 'Rascunho',
            self::Enviando => 'Enviando',
            self::Enviada => 'Enviada',
            self::Falhou => 'Falhou',
        };
    }
}
