<?php

namespace App\Enums;

enum CondicaoBrinde: string
{
    case ValorTotal = 'valor_total';
    case ValorCategoria = 'valor_categoria';
    case ProdutoGatilho = 'produto_gatilho';

    public function label(): string
    {
        return match ($this) {
            self::ValorTotal => 'Valor total do carrinho',
            self::ValorCategoria => 'Valor por categoria',
            self::ProdutoGatilho => 'Produto gatilho',
        };
    }
}
