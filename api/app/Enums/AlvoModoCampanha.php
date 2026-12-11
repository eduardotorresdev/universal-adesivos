<?php

namespace App\Enums;

enum AlvoModoCampanha: string
{
    case Segmento = 'segmento';
    case Global = 'global';
    case ForaDeSegmento = 'fora_de_segmento';

    public function label(): string
    {
        return match ($this) {
            self::Segmento => 'Por segmento',
            self::Global => 'Todos (global)',
            self::ForaDeSegmento => 'Fora de qualquer segmento',
        };
    }
}
