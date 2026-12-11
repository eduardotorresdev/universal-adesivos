<?php

namespace App\Enums;

enum PedidoStatus: string
{
    case Confirmado = 'confirmado';
    case EmSeparacao = 'em_separacao';
    case Separado = 'separado';
    case Entregue = 'entregue';
    case Cancelado = 'cancelado';

    public function label(): string
    {
        return match ($this) {
            self::Confirmado => 'Confirmado',
            self::EmSeparacao => 'Em separação',
            self::Separado => 'Separado',
            self::Entregue => 'Entregue',
            self::Cancelado => 'Cancelado',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Confirmado => 'info',
            self::EmSeparacao => 'warning',
            self::Separado => 'warning',
            self::Entregue => 'success',
            self::Cancelado => 'danger',
        };
    }

    public static function pipeline(): array
    {
        return [
            self::Confirmado,
            self::EmSeparacao,
            self::Separado,
            self::Entregue,
        ];
    }
}
