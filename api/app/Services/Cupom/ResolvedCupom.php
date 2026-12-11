<?php

namespace App\Services\Cupom;

use App\Models\Cupom;

class ResolvedCupom
{
    public function __construct(
        public readonly Cupom $cupom,
        public readonly float $desconto,
    ) {
    }
}
