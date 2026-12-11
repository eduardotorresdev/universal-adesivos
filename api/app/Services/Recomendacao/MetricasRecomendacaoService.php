<?php

namespace App\Services\Recomendacao;

/**
 * Agrega o funil de recomendação (disparo/servida/vista/conversao) a partir de linhas
 * já contadas (GROUP BY tipo [, chave]) — não toca no banco, para ser testável isoladamente
 * (ADR 0012, emenda "leitura de métricas #93"; contrato reusado por #95).
 */
class MetricasRecomendacaoService
{
    /**
     * @param  array<string,int>  $counts  contagem por tipo, ex.: ['disparo' => 10, 'servida' => 6]
     */
    public function montarFunil(array $counts): array
    {
        $disparo = $counts['disparo'] ?? 0;
        $servida = $counts['servida'] ?? 0;
        $vista = $counts['vista'] ?? 0;
        $conversao = $counts['conversao'] ?? 0;

        // (float) no numerador força divisão float — PHP retorna int quando ambos operandos são int e o resultado é exato.
        $taxa = fn (int $num, int $den) => $den === 0 ? null : (float) $num / $den;
        $conversaoVista = $taxa($conversao, $vista);

        return [
            'disparo' => $disparo,
            'servida' => $servida,
            'vista' => $vista,
            'conversao' => $conversao,
            'taxas' => [
                'servida_disparo' => $taxa($servida, $disparo),
                'vista_servida' => $taxa($vista, $servida),
                'conversao_vista' => $conversaoVista,
            ],
            'headline' => $conversaoVista,
        ];
    }

    /**
     * Funil somando todas as linhas, sem quebra por chave.
     *
     * @param  iterable<array{tipo:string,total:int}>  $linhas
     */
    public function global(iterable $linhas): array
    {
        $counts = [];

        foreach ($linhas as $linha) {
            $counts[$linha['tipo']] = ($counts[$linha['tipo']] ?? 0) + $linha['total'];
        }

        return $this->montarFunil($counts);
    }

    /**
     * Funil por regra (`recomendacao_id`), uma entrada por regra que teve eventos.
     *
     * @param  iterable<array{recomendacao_id:?int,tipo:string,total:int}>  $linhas
     */
    public function porRegra(iterable $linhas): array
    {
        return $this->porChave($linhas, 'recomendacao_id');
    }

    /**
     * Funil por produto recomendado (`produto_recomendado_id`), uma entrada por produto.
     *
     * @param  iterable<array{produto_recomendado_id:?int,tipo:string,total:int}>  $linhas
     */
    public function porProduto(iterable $linhas): array
    {
        return $this->porChave($linhas, 'produto_recomendado_id');
    }

    /**
     * Funil agrupado por uma chave arbitrária (`recomendacao_id`/`produto_recomendado_id`
     * p/ o cross-sell; `brinde_id`/`produto_brinde_id` p/ o Brinde, #95). Serviço é
     * agnóstico de domínio: opera só sobre `{<campo>,tipo,total}`. Linhas com chave nula
     * são ignoradas. Uma entrada por chave, com `id` = valor da chave.
     *
     * @param  iterable<array{tipo:string,total:int}>  $linhas
     */
    public function porChave(iterable $linhas, string $campo): array
    {
        $grupos = [];

        foreach ($linhas as $linha) {
            $chave = $linha[$campo];

            if ($chave === null) {
                continue;
            }

            $grupos[$chave][$linha['tipo']] = ($grupos[$chave][$linha['tipo']] ?? 0) + $linha['total'];
        }

        $resultado = [];

        foreach ($grupos as $chave => $counts) {
            $resultado[] = array_merge(['id' => $chave], $this->montarFunil($counts));
        }

        return $resultado;
    }

    /**
     * Série diária: uma entrada por dia com o funil de contagens (sem taxas) daquele dia.
     *
     * @param  iterable<array{dia:string,tipo:string,total:int}>  $linhas
     */
    public function montarSerie(iterable $linhas): array
    {
        $porDia = [];

        foreach ($linhas as $linha) {
            $porDia[$linha['dia']][$linha['tipo']] = ($porDia[$linha['dia']][$linha['tipo']] ?? 0) + $linha['total'];
        }

        ksort($porDia);

        $resultado = [];

        foreach ($porDia as $dia => $counts) {
            $resultado[] = [
                'dia' => $dia,
                'disparo' => $counts['disparo'] ?? 0,
                'servida' => $counts['servida'] ?? 0,
                'vista' => $counts['vista'] ?? 0,
                'conversao' => $counts['conversao'] ?? 0,
            ];
        }

        return $resultado;
    }
}
