<?php

namespace App\Services\Recomendacao;

use Illuminate\Support\Collection;

class RecomendacaoAvaliacaoResultado
{
    /**
     * @param  Collection<int,\App\Models\Recomendacao>  $disparo  regras cujo gatilho casou o carrinho, antes de qualquer exclusão
     * @param  Collection<int,\App\Models\Recomendacao>  $servidas  regras finais (rankeadas, deduplicadas, limitadas ao teto)
     */
    public function __construct(
        public readonly Collection $disparo,
        public readonly Collection $servidas,
    ) {
    }
}
