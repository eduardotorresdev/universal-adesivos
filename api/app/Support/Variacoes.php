<?php

namespace App\Support;

use App\Models\Produto;

/**
 * Variações de produto (#180, ADR 0019): grupos de opção no Produto e o
 * detalhamento da quantidade de uma linha (carrinho/pedido) por combinação.
 *
 * O servidor é tolerante (mesma postura da reconciliação do carrinho, ADR 0009):
 * combinação que não existe (mais) no produto é descartada, nunca derruba a linha.
 */
class Variacoes
{
    public const MAX_GRUPOS = 3;

    public const MAX_VALORES = 30;

    /** Teto por combinação — acima disso a entrada é descartada como inválida. */
    public const MAX_QUANTIDADE = 9999;

    /** Variantes = versão + cor (ADR 0022, fase 2): até 5 cores distintas, todas opcionais. */
    public const MAX_CORES = 5;

    /** Nome do grupo único que o app antigo (vc ≤ 14) recebe no lugar das variantes. */
    public const GRUPO_LEGADO = 'Opção';

    /** Bicolor numa variante só: "Branco/Preto" (ver `coresDoNome`). */
    public const SEPARADOR_DE_CORES = '/';

    /**
     * Grupos de opção limpos do produto: [['nome' => 'Cor', 'valores' => ['Azul', ...]], ...].
     */
    public static function grupos(?Produto $produto): array
    {
        return self::limparGrupos($produto?->variacoes);
    }

    public static function limparGrupos(mixed $grupos): array
    {
        if (! is_array($grupos)) {
            return [];
        }

        $limpos = [];
        foreach ($grupos as $grupo) {
            $nome = is_array($grupo) ? trim((string) ($grupo['nome'] ?? '')) : '';
            $valores = [];
            foreach ((is_array($grupo) && is_array($grupo['valores'] ?? null)) ? $grupo['valores'] : [] as $valor) {
                $valor = is_scalar($valor) ? trim((string) $valor) : '';
                if ($valor !== '' && ! in_array($valor, $valores, true)) {
                    $valores[] = $valor;
                }
            }

            if ($nome !== '' && count($valores) > 0) {
                $limpos[] = ['nome' => $nome, 'valores' => $valores];
            }
        }

        return $limpos;
    }

    /**
     * Detalhamento válido para o produto, com combinações repetidas somadas.
     * `null` quando o produto não tem variações ou nada do que veio é válido.
     *
     * @return array<int, array{opcoes: array<int, string>, quantidade: int}>|null
     */
    public static function normalizar(?Produto $produto, mixed $entrada): ?array
    {
        // Variante única não vira grupo (sem seletor), mas o app já distribuído ainda a manda como "Opção".
        $unica = self::varianteUnica($produto);
        $grupos = self::grupos($produto) ?: ($unica ? [['nome' => self::GRUPO_LEGADO, 'valores' => [self::rotulo($unica)]]] : []);
        if (count($grupos) === 0 || ! is_array($entrada)) {
            return null;
        }

        $porChave = [];
        foreach ($entrada as $linha) {
            $opcoes = is_array($linha) && is_array($linha['opcoes'] ?? null) ? array_values($linha['opcoes']) : null;
            $quantidade = is_array($linha) ? (int) ($linha['quantidade'] ?? 0) : 0;

            if ($opcoes === null || count($opcoes) !== count($grupos) || $quantidade < 1 || $quantidade > self::MAX_QUANTIDADE) {
                continue;
            }

            foreach ($grupos as $i => $grupo) {
                if (! is_scalar($opcoes[$i]) || ! in_array((string) $opcoes[$i], $grupo['valores'], true)) {
                    continue 2;
                }
                $opcoes[$i] = (string) $opcoes[$i];
            }

            $chave = json_encode($opcoes);
            $porChave[$chave] ??= ['opcoes' => $opcoes, 'quantidade' => 0];
            $porChave[$chave]['quantidade'] += $quantidade;
        }

        return count($porChave) > 0 ? array_values($porChave) : null;
    }

    public static function total(?array $variacoes): int
    {
        return array_sum(array_column($variacoes ?? [], 'quantidade'));
    }

    /** "2× KS / Azul, 1× ES / Preto" — rótulo de leitura (PDF, CMS, área do cliente). */
    public static function resumo(?array $variacoes): ?string
    {
        if (empty($variacoes)) {
            return null;
        }

        return collect($variacoes)
            ->map(fn ($v) => ((int) ($v['quantidade'] ?? 0)).'× '.implode(' / ', (array) ($v['opcoes'] ?? [])))
            ->implode(', ');
    }

    /** "KSS / Vermelho": versão e cor presentes, nessa ordem. Também é o valor do grupo legado. */
    public static function rotulo(array $variante): string
    {
        return implode(' / ', array_filter([$variante['versao'] ?? null, $variante['cor']['nome'] ?? null], 'filled'));
    }

    /**
     * Variantes limpas: [['versao' => 'KSS'|null, 'cor' => ['nome' => 'Vermelho', 'hex' => '#d92828']|null], ...],
     * sem repetidas (mesmo rótulo) e sem as vazias. Não impõe tetos (o ProdutoRequest valida).
     */
    public static function limparVariantes(mixed $variantes): array
    {
        $limpas = [];
        foreach (is_array($variantes) ? $variantes : [] as $v) {
            $v = is_array($v) ? $v : [];
            $versao = is_scalar($v['versao'] ?? null) ? trim((string) $v['versao']) : '';
            $nome = is_array($v['cor'] ?? null) && is_scalar($v['cor']['nome'] ?? null) ? trim((string) $v['cor']['nome']) : '';
            $hex = $nome !== '' && is_scalar($v['cor']['hex'] ?? null) ? strtolower(trim((string) $v['cor']['hex'])) : '';

            $variante = [
                'versao' => $versao !== '' ? $versao : null,
                'cor' => $nome !== '' ? ['nome' => $nome, 'hex' => preg_match('/^#[0-9a-f]{6}$/', $hex) ? $hex : null] : null,
            ];
            $rotulo = self::rotulo($variante);
            if ($rotulo !== '') {
                $limpas[mb_strtolower($rotulo)] ??= $variante;
            }
        }

        return array_values($limpas);
    }

    /** Cores distintas (por nome, sem caixa) das variantes. */
    public static function totalDeCores(array $variantes): int
    {
        return count(array_unique(array_map(fn ($v) => mb_strtolower($v['cor']['nome'] ?? ''), array_filter($variantes, fn ($v) => ! empty($v['cor'])))));
    }

    /**
     * Cópia derivada para o app antigo: as variantes viram os valores de um único grupo "Opção". Com uma variante só
     * não há o que escolher: sem grupo (nenhum app nem o site mostram seletor) e o pedido leva a variante sozinho.
     */
    public static function gruposLegados(array $variantes): array
    {
        return count($variantes) > 1 ? [['nome' => self::GRUPO_LEGADO, 'valores' => array_map(self::rotulo(...), $variantes)]] : [];
    }

    /**
     * Snapshot da variante em cada linha do detalhamento (aditivo: `opcoes`/`quantidade` seguem iguais).
     * Só quando o produto tem variantes e a linha casa, pelo rótulo, com uma delas.
     */
    public static function comSnapshotDaVariante(?Produto $produto, ?array $variacoes, int $quantidade = 0): ?array
    {
        $porRotulo = collect(self::limparVariantes($produto?->variantes))->keyBy(fn ($v) => self::rotulo($v));
        // Variante única: o cliente não escolhe nada (sem seletor), o item leva a variante (e a cor) mesmo assim.
        if ($variacoes === null && $porRotulo->count() === 1 && $quantidade > 0) {
            return [['opcoes' => [$porRotulo->keys()->first()], 'quantidade' => $quantidade, 'variante' => $porRotulo->first()]];
        }
        if ($variacoes === null || $porRotulo->isEmpty()) {
            return $variacoes;
        }

        return array_map(function ($linha) use ($porRotulo) {
            $v = count($linha['opcoes'] ?? []) === 1 ? $porRotulo->get($linha['opcoes'][0]) : null;

            return $v ? $linha + ['variante' => $v] : $linha;
        }, $variacoes);
    }

    /** A variante do produto quando ele tem exatamente uma (cor única, ou bicolor numa variante só). */
    public static function varianteUnica(?Produto $produto): ?array
    {
        $variantes = self::limparVariantes($produto?->variantes);

        return count($variantes) === 1 ? $variantes[0] : null;
    }

    /**
     * Cores de um nome de cor de variante: "Preto" → ["Preto"]; bicolor "Branco/Preto" → ["Branco", "Preto"] (o produto
     * aparece no filtro das duas). Comparação sem caixa e sem espaço nas pontas, como `limparVariantes`.
     */
    public static function coresDoNome(string $nome): array
    {
        return array_values(array_filter(array_map('trim', explode(self::SEPARADOR_DE_CORES, $nome)), fn ($c) => $c !== ''));
    }
}
