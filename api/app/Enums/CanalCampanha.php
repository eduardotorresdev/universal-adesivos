<?php

namespace App\Enums;

enum CanalCampanha: string
{
    case Whatsapp = 'whatsapp';
    case Notificacoes = 'notificacoes';

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::Notificacoes => 'Notificações no app',
        };
    }
}
