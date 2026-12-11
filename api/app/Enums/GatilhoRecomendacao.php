<?php

namespace App\Enums;

enum GatilhoRecomendacao: string
{
    case Produto = 'produto';
    case Categoria = 'categoria';
    case Global = 'global';

    public function label(): string
    {
        return match ($this) {
            self::Produto => 'Produto no carrinho',
            self::Categoria => 'Categoria no carrinho',
            self::Global => 'Global (baseline)',
        };
    }
}
