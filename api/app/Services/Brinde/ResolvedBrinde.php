<?php

namespace App\Services\Brinde;

use App\Models\Brinde;
use App\Models\Produto;

class ResolvedBrinde
{
    public function __construct(
        public readonly Brinde $brinde,
        public readonly Produto $produtoBrinde,
        public readonly int $quantidade,
    ) {
    }

    /**
     * Shape do payload de API (carrinho e validacoes) — ver plano §5.
     *
     * @return array{brinde_id:int,nome:string,produto:Produto,quantidade:int}
     */
    public function toArray(): array
    {
        return [
            'brinde_id' => $this->brinde->id,
            'nome' => $this->brinde->nome,
            'produto' => $this->produtoBrinde,
            'quantidade' => $this->quantidade,
        ];
    }
}
