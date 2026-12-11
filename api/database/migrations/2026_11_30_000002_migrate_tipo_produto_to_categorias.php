<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ADR 0020, fase 1: cada opção do filtro `tipo_produto` vira uma categoria de 1º nível
 * (mesmo slug, então `preferencias.interesses` segue válido) e as categorias de hoje viram
 * filhas do tipo que o antigo `FiltroSyncService::slugsPorCategoria` dava a elas.
 * Idempotente; sem o filtro `tipo_produto` (banco novo/já migrado) não faz nada.
 */
return new class extends Migration
{
    /** Cópia congelada do mapa que existia em FiltroSyncService (id da categoria → tipos). */
    private const TIPO_POR_CATEGORIA = [
        1 => 'protetores', 2 => 'protetores', 3 => 'protetores', 4 => 'protetores', 5 => 'protetores',
        6 => 'kit-tank', 7 => 'kit-tank', 8 => 'kit-tank', 9 => 'kit-tank',
        10 => 'capas', 12 => 'capas', 20 => 'capas', 21 => 'capas',
        11 => 'utilitarios', 13 => 'protetores',
        14 => 'adesivos', 15 => 'rodas', // 15 era adesivos+rodas; decisão de produto: filha de Rodas
        16 => 'porta-documentos', 17 => 'manetes', 19 => 'kit-tank', 22 => 'kit-tank',
        24 => 'protetores', 26 => 'protetores', 25 => 'vestuario', // decisão de produto: não viram botões próprios
    ];

    /** Cópia congelada dos termos de título que davam tipo (FiltroSyncService::slugsPorTitulo), na ordem do mapa. */
    private const TIPO_POR_TITULO = [
        'pedaleiras' => ['ped.', 'pedaleira'],
        'guidao' => ['guidao', 'manopla', 'alongador', 'adaptador', 'travessa'],
        'fixacao' => ['grampo', 'parafuso'],
        'amarracao' => ['cinta', 'elastico', 'rede elastica'],
        'rodas' => ['roda', 'raio', 'valvula'],
        'vestuario' => ['touca', 'manguito'],
    ];

    public function up()
    {
        $filtroId = DB::table('filtros')->where('slug', 'tipo_produto')->value('id');
        if (! $filtroId) {
            return;
        }

        $opcoes = DB::table('filtro_opcoes')->where('filtro_id', $filtroId)->orderBy('id')->get();
        $antes = $this->tiposPorProduto($filtroId);

        $movidos = [];
        DB::transaction(function () use ($opcoes, $antes, $filtroId, &$movidos) {
            // Lidos antes de criar os tipos: num banco sem as categorias 24–26 (QA) os tipos novos ganham esses ids e não podem ser pendurados pelo mapa.
            $mapeadas = DB::table('categorias')->whereIn('id', array_keys(self::TIPO_POR_CATEGORIA))->whereNull('deleted_at')->pluck('id')->all();
            $comCategoria = array_flip(array_map(fn ($id) => self::TIPO_POR_CATEGORIA[$id], $mapeadas));
            $tipoId = [];
            foreach ($opcoes as $opcao) {
                // Slug já usado por uma categoria (MANETES, PEDALEIRAS): ela vira o tipo, com o rótulo dele.
                $existente = DB::table('categorias')->where('slug', $opcao->slug)->whereNull('deleted_at')->first();
                $tipoId[$opcao->slug] = $existente->id ?? DB::table('categorias')->insertGetId([
                    'title' => $opcao->label,
                    'slug' => $opcao->slug,
                    // Tipo sem categoria nasce inativo: não vira cartão vazio no site; o CMS ativa quando houver produto.
                    'status_id' => $opcao->is_active && isset($comCategoria[$opcao->slug]) ? 1 : 2,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($existente) {
                    DB::table('categorias')->where('id', $existente->id)->update(['parent_id' => null, 'title' => $opcao->label]);
                }
            }

            foreach ($mapeadas as $categoriaId) {
                $slug = self::TIPO_POR_CATEGORIA[$categoriaId];
                if (isset($tipoId[$slug]) && $tipoId[$slug] !== $categoriaId) {
                    DB::table('categorias')->where('id', $categoriaId)->whereNull('parent_id')->update(['parent_id' => $tipoId[$slug]]);
                }
            }

            $movidos = $this->moverPorTitulo($antes);

            // Os tipos agora vêm da árvore; o deploy não recria (FiltroSyncService.syncTaxonomia).
            DB::table('filtro_opcoes')->where('filtro_id', $filtroId)->delete(); // cascata nos vínculos
            DB::table('filtros')->where('id', $filtroId)->delete();
        });

        $this->relatar($antes, $movidos);
    }

    public function down()
    {
        // Só de ida: apaga o filtro tipo_produto e move produtos de categoria. Rollback = restaurar backup do banco.
    }

    /** @return array<int, array{title: string, tipos: string}> */
    private function tiposPorProduto(int $filtroId): array
    {
        return DB::table('produto_filtro_opcoes as pf')
            ->join('filtro_opcoes as o', 'o.id', '=', 'pf.filtro_opcao_id')
            ->where('o.filtro_id', $filtroId)
            ->orderBy('o.slug')
            ->get(['pf.produto_id', 'o.slug'])
            ->groupBy('produto_id')
            ->map(fn ($rows) => $rows->pluck('slug')->all())
            ->all();
    }

    /**
     * Produto cujo tipo antigo veio do título (ex.: "Cinta" em PRODUTOS VARIADOS -> amarração) e que
     * pela categoria cairia em outro tipo vai para a categoria do tipo do título (a 1ª, na ordem do mapa).
     * Roda uma vez, na migration; não deduz nada no deploy nem em runtime.
     *
     * @return array<int, array{para: string, candidatos: string[]}>
     */
    private function moverPorTitulo(array $antes): array
    {
        $movidos = [];
        $produtos = DB::table('produtos as p')
            ->join('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->leftJoin('categorias as pai', 'pai.id', '=', 'c.parent_id')
            ->whereNull('p.deleted_at')
            ->get(['p.id', 'p.title', DB::raw('coalesce(pai.slug, c.slug) as tipo')]);

        foreach ($produtos as $p) {
            $texto = Str::lower(Str::ascii($p->title));
            $candidatos = [];
            foreach (self::TIPO_POR_TITULO as $slug => $termos) {
                foreach ($termos as $termo) {
                    if (str_contains($texto, $termo)) {
                        $candidatos[] = $slug;
                        break;
                    }
                }
            }
            $candidatos = array_values(array_intersect($candidatos, $antes[$p->id] ?? []));

            if ($candidatos && ! in_array($p->tipo, $candidatos, true)) {
                $destino = DB::table('categorias')->where('slug', $candidatos[0])->whereNull('parent_id')->whereNull('deleted_at')->first();
                if ($destino) {
                    DB::table('produtos')->where('id', $p->id)->update(['categoria_id' => $destino->id]);
                    DB::table('categorias')->where('id', $destino->id)->update(['status_id' => 1]); // senão o produto some da loja
                    $movidos[$p->id] = ['para' => $candidatos[0], 'candidatos' => $candidatos];
                }
            }
        }

        return $movidos;
    }

    /** Lista os produtos cujo tipo muda (o novo é o 1º nível da categoria do produto). */
    private function relatar(array $antes, array $movidos): void
    {
        $linhas = [];
        $produtos = DB::table('produtos as p')
            ->join('categorias as c', 'c.id', '=', 'p.categoria_id')
            ->leftJoin('categorias as pai', 'pai.id', '=', 'c.parent_id')
            ->whereNull('p.deleted_at')
            ->get(['p.id', 'p.title', 'c.title as categoria', DB::raw('coalesce(pai.slug, c.slug) as tipo')]);

        foreach ($produtos as $p) {
            $velho = $antes[$p->id] ?? [];
            $mov = $movidos[$p->id] ?? null;
            $kind = $mov ? 'MOVIDO' : (! $velho ? 'GANHOU' : ($velho !== [$p->tipo] ? 'PERDEU' : null));
            if ($kind) {
                $obs = $mov && count($mov['candidatos']) > 1 ? 'candidatos: '.implode(',', $mov['candidatos']) : '';
                $linhas[] = implode("\t", [$kind, $p->id, Str::limit($p->title, 60), $p->categoria, implode(',', $velho) ?: '-', $p->tipo, $obs]);
            }
        }

        if (app()->runningUnitTests()) {
            return;
        }

        fwrite(STDOUT, sprintf("\n[tipo_produto -> categorias] %d produtos mudam de tipo (kind, id, titulo, categoria, tipos antes, tipo agora, obs):\n%s\n", count($linhas), implode("\n", $linhas)));
    }
};
