<?php

namespace App\Support;

/**
 * Deep link de um canal de atendimento (config('empresa.canais')) para o site.
 * O app monta o mesmo link do lado dele (modules/atendimento: canalUrl).
 */
class CanalAtendimento
{
    public const MENSAGEM_WHATSAPP = 'Olá, gostaria de saber mais dos produtos!';

    public static function href(array $canal): string
    {
        return match ($canal['tipo']) {
            'whatsapp' => 'https://wa.me/'.$canal['destino'].'?text='.rawurlencode(self::MENSAGEM_WHATSAPP),
            'telefone' => 'tel:+'.$canal['destino'],
            'email' => 'mailto:'.$canal['destino'],
        };
    }

    /** Ícone Font Awesome do canal. */
    public static function icone(array $canal): string
    {
        return match ($canal['tipo']) {
            'whatsapp' => 'fa-brands fa-whatsapp',
            'telefone' => 'fa-solid fa-phone',
            'email' => 'fa-solid fa-envelope',
        };
    }
}
