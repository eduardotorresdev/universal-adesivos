<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Regra do preço em massa do CMS (#166), sem banco: agrupa as embalagens e monta o plano (o que muda e
 * quem fica de fora, e por quê). O dono simplificou: um preço absoluto por embalagem e, opcional, o
 * preço antigo (riscado, `prev_price`); sem ele o riscado é apagado. A prévia e a alteração usam o
 * mesmo plano, então a contagem da prévia é a que o POST confere (`esperado`).
 */
final class PrecoEmMassa
{
    public const MAXIMO = 999999.99; // double(8,2) de quantidade_produtos

    /** Embalagem equivalente: tipo de quantidade + quantidade. */
    public static function chave(object $linha): string
    {
        return $linha->quantidade_tipo_id.'-'.$linha->quantidade;
    }

    /**
     * Grupos de embalagem da seleção (os maiores primeiro), com quantos produtos têm cada um e quantos
     * têm riscado hoje (o CMS avisa que eles o perdem quando a alteração não é promocional).
     */
    public static function grupos(Collection $linhas): array
    {
        return $linhas->groupBy(fn ($l) => self::chave($l))
            ->map(fn (Collection $g, string $chave) => [
                'chave' => $chave,
                'label' => Str::ucfirst($g->first()->label),
                'produtos' => $g->pluck('produto_id')->unique()->count(),
                'com_riscado' => $g->whereNotNull('prev_price')->pluck('produto_id')->unique()->count(),
            ])
            ->sortByDesc('produtos')
            ->values()
            ->all();
    }

    /**
     * @param  int  $selecionados  produtos da seleção
     * @param  Collection  $linhas  embalagens (quantidade_produtos) dos produtos selecionados, com `label`
     * @return array{alterar: int, fora: array<string, int>, mudancas: list<array>}
     */
    public static function plano(int $selecionados, Collection $linhas, string $embalagem, float $preco, ?float $precoAntigo): array
    {
        $alvo = $linhas->filter(fn ($l) => self::chave($l) === $embalagem);
        $fora = ['sem_embalagem' => $selecionados - $alvo->pluck('produto_id')->unique()->count(), 'sem_mudanca' => 0];
        $mudancas = [];

        foreach ($alvo->groupBy('produto_id') as $doProduto) {
            $mudou = false;
            foreach ($doProduto as $linha) {
                $antes = (float) $linha->price;
                $riscadoAntes = $linha->prev_price === null ? null : (float) $linha->prev_price;
                if ($preco === $antes && $precoAntigo === $riscadoAntes) {
                    continue;
                }
                $mudou = true;
                $mudancas[] = [
                    'quantidade_produto_id' => $linha->id,
                    'produto_id' => $linha->produto_id,
                    'embalagem' => Str::ucfirst($linha->label),
                    'price_antes' => $antes,
                    'prev_price_antes' => $riscadoAntes,
                    'price_depois' => $preco,
                    'prev_price_depois' => $precoAntigo,
                ];
            }
            if (! $mudou) {
                $fora['sem_mudanca']++;
            }
        }

        return ['alterar' => count(array_unique(array_column($mudancas, 'produto_id'))), 'fora' => $fora, 'mudancas' => $mudancas];
    }
}
