<?php

namespace App\Services;

use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FiltroSyncService
{
    public function syncDefaults(): void
    {
        DB::transaction(function () {
            $this->syncTaxonomia();
            $this->syncProdutos();
            // Espelho dos filtros na árvore (ADR 0022): a navegação nova lê os nós, o contrato legado segue nas tabelas.
            app(CategoriaArvoreService::class)->sincronizarEspelho();
        });
    }

    private function syncTaxonomia(): void
    {
        $this->filtro('marca_moto', 'Marca da moto', 'moto', null, 20);
        $this->filtro('modelo_moto', 'Modelo da moto', 'moto', 'marca_moto', 30);
        $this->filtro('cilindrada', 'Cilindrada', 'moto', 'modelo_moto', 40);
        $this->filtro('ano', 'Ano', 'moto', 'cilindrada', 50);
        $this->filtro('cor', 'Cor', 'visual', null, 60);
        $this->filtro('acabamento', 'Acabamento', 'visual', null, 70);
        $this->filtro('tema', 'Tema', 'visual', null, 80);

        foreach ([
            'honda' => 'Honda',
            'yamaha' => 'Yamaha',
            'universal' => 'Universal',
        ] as $slug => $label) {
            $this->opcao('marca_moto', $slug, $label);
        }

        foreach ([
            'honda' => ['biz', 'titan', 'fan', 'cg', 'bros', 'xre', 'cb-twister', 'pop', 'crf', 'pcx', 'tornado'],
            'yamaha' => ['fazer', 'ybr-factor', 'xtz', 'lander', 'crypton'],
        ] as $marca => $modelos) {
            foreach ($modelos as $modelo) {
                $this->opcao('modelo_moto', $modelo, Str::headline(str_replace('-', ' ', $modelo)), $marca);
            }
        }

        foreach ([100, 110, 125, 150, 160, 190, 230, 250, 300] as $cc) {
            $this->opcao('cilindrada', (string) $cc, (string) $cc);
        }

        foreach ([
            ['ate-2007', 'Até 2007', null, 2007],
            ['ate-2008', 'Até 2008', null, 2008],
            ['2008', '2008', 2008, 2008],
            ['2009-2010', '2009 a 2010', 2009, 2010],
            ['2009-2013', '2009 a 2013', 2009, 2013],
            ['2009-2015', '2009 a 2015', 2009, 2015],
            ['ate-2017', 'Até 2017', null, 2017],
            ['2018-2022', '2018 a 2022', 2018, 2022],
            ['2018-acima', '2018+', 2018, null],
            ['todas', 'Todas', null, null],
        ] as [$slug, $label, $inicio, $fim]) {
            $this->opcao('ano', $slug, $label, null, null, $inicio, $fim);
        }

        foreach ([
            'preto', 'branco', 'vermelho', 'azul', 'prata', 'dourado', 'bege', 'rosa', 'laranja', 'verde', 'amarelo',
        ] as $cor) {
            $this->opcao('cor', $cor, Str::headline($cor), null, ['hex' => $this->hexCor($cor)]);
        }

        foreach (['cromado', 'refletivo', 'grafitado', '3d', 'liso', 'neon'] as $acabamento) {
            $this->opcao('acabamento', $acabamento, Str::headline($acabamento));
        }

        foreach ([
            'monster', 'red-bull', 'ims', 'fox', 'flamengo', 'fe', 'personagens', 'floral', 'asa', 'super-herois', 'sortidos',
        ] as $tema) {
            $this->opcao('tema', $tema, Str::headline(str_replace('-', ' ', $tema)));
        }

        FiltroOpcao::query()
            ->whereIn('slug', ['honda', 'yamaha'])
            ->whereHas('Filtro', fn ($query) => $query->where('slug', 'tema'))
            ->update(['is_active' => false]);
    }

    private function syncProdutos(): void
    {
        $opcoes = FiltroOpcao::query()
            ->with('Filtro')
            ->get()
            ->keyBy(fn (FiltroOpcao $opcao) => "{$opcao->Filtro->slug}:{$opcao->slug}");

        // Depois da migração da árvore o vínculo de filtro é curado: o deploy só deduz para produto sem nenhum vínculo
        // (R8). A tela "Onde aparece" (3b) já existe, mas a dedução fica: produto sem vínculo (ex.: `categoria_ids: []` ou criado
        // fora do CMS) voltaria a ficar fora dos chips do app antigo; ele recebe Universal de novo no deploy. Remover só na contração.
        $migrada = app(CategoriaArvoreService::class)->estado(CategoriaArvoreService::ESTADO_MIGRADA);

        Produto::query()->each(function (Produto $produto) use ($opcoes, $migrada) {
            if ($migrada && $produto->FiltroOpcoes()->exists()) {
                return;
            }
            $slugs = collect()
                ->merge($this->slugsPorCategoria((int) $produto->categoria_id))
                ->merge($this->slugsPorTitulo($produto->title));

            if (! $slugs->contains(fn (string $slug) => str_starts_with($slug, 'marca_moto:'))) {
                $slugs->push('marca_moto:universal');
            }

            $slugs = $slugs->unique()->values();

            $ids = $slugs
                ->map(fn (string $slug) => $opcoes->get($slug)?->id)
                ->filter()
                ->values()
                ->all();

            if (count($ids)) {
                $produto->FiltroOpcoes()->syncWithoutDetaching($ids);
            }
        });
    }

    private function slugsPorCategoria(int $categoriaId): array
    {
        return match ($categoriaId) {
            1, 2 => ['marca_moto:honda', 'modelo_moto:biz', 'cilindrada:125', 'ano:ate-2017'],
            3 => ['marca_moto:honda', 'modelo_moto:biz', 'cilindrada:125', 'ano:2009-2010'],
            4 => ['marca_moto:honda', 'modelo_moto:biz', 'cilindrada:125', 'ano:2008'],
            5 => ['marca_moto:honda', 'modelo_moto:biz', 'cilindrada:100', 'ano:ate-2007'],
            6 => ['marca_moto:honda', 'modelo_moto:titan', 'modelo_moto:cb-twister', 'cilindrada:160', 'cilindrada:250'],
            7 => ['marca_moto:honda', 'modelo_moto:titan', 'cilindrada:150'],
            8 => ['marca_moto:honda', 'modelo_moto:bros', 'cilindrada:150'],
            9 => ['marca_moto:honda', 'modelo_moto:bros', 'modelo_moto:xre', 'cilindrada:160', 'cilindrada:190'],
            13 => ['marca_moto:honda', 'modelo_moto:biz', 'ano:2018-2022'],
            19 => ['marca_moto:honda', 'modelo_moto:cb-twister', 'cilindrada:250'],
            default => [],
        };
    }

    private function slugsPorTitulo(string $title): array
    {
        $texto = Str::lower(Str::ascii($title));
        $slugs = [];

        $matches = [
            'marca_moto:honda' => ['honda', 'biz', 'titan', 'fan', 'cg', 'bros', 'xre', 'twist', 'cb ', 'pop', 'crf', 'pcx'],
            'marca_moto:yamaha' => ['yamaha', 'fazer', 'ybr', 'factor', 'xtz', 'lander', 'crypton'],
            'modelo_moto:biz' => ['biz'],
            'modelo_moto:titan' => ['titan'],
            'modelo_moto:fan' => ['fan'],
            'modelo_moto:cg' => ['cg'],
            'modelo_moto:bros' => ['bros', 'bross'],
            'modelo_moto:xre' => ['xre'],
            'modelo_moto:cb-twister' => ['twist', 'cb250', 'cb 250', 'cb 300', 'cb300'],
            'modelo_moto:pop' => ['pop'],
            'modelo_moto:crf' => ['crf'],
            'modelo_moto:pcx' => ['pcx'],
            'modelo_moto:fazer' => ['fazer'],
            'modelo_moto:ybr-factor' => ['ybr', 'factor'],
            'modelo_moto:xtz' => ['xtz'],
            'modelo_moto:lander' => ['lander'],
            'modelo_moto:crypton' => ['crypton'],
        ];

        foreach ($matches as $slug => $terms) {
            foreach ($terms as $term) {
                if (str_contains($texto, $term)) {
                    $slugs[] = $slug;
                    break;
                }
            }
        }

        foreach ([100, 110, 125, 150, 160, 190, 230, 250, 300] as $cc) {
            if (preg_match("/(^|[^0-9]){$cc}([^0-9]|$)/", $texto)) {
                $slugs[] = "cilindrada:$cc";
            }
        }

        foreach ([
            'preto' => ['preto', 'preta', 'pto', 'pta'],
            'branco' => ['branco', 'branca'],
            'vermelho' => ['vermelho', 'vermelha', 'verm', 'vm'],
            'azul' => ['azul', 'az mar'],
            'prata' => ['prata'],
            'dourado' => ['dourado', 'dourada'],
            'bege' => ['bege', 'beje'],
            'rosa' => ['rosa', 'pink'],
            'laranja' => ['laranja'],
            'verde' => ['verde'],
            'amarelo' => ['amarelo', 'amarela'],
        ] as $cor => $terms) {
            foreach ($terms as $term) {
                if (str_contains($texto, $term)) {
                    $slugs[] = "cor:$cor";
                    break;
                }
            }
        }

        foreach ([
            'acabamento:cromado' => ['crom', 'cromada', 'cromado'],
            'acabamento:refletivo' => ['refletivo', 'refletiva'],
            'acabamento:grafitado' => ['grafitada', 'grafitado'],
            'acabamento:3d' => ['3d'],
            'acabamento:liso' => ['lisa', 'liso'],
            'acabamento:neon' => ['neon'],
            'tema:monster' => ['monster'],
            'tema:red-bull' => ['red bull', 'redbul', 'red bul'],
            'tema:ims' => ['ims'],
            'tema:fox' => ['fox'],
            'tema:flamengo' => ['flamengo'],
            'tema:fe' => [' fe ', 'jesus', 'deus', 'terco', 'pastor'],
            'tema:personagens' => ['betty', 'pucca', 'puca', 'minnie', 'penelop', 'batman', 'supermam', 'capitao', 'justiceiro'],
            'tema:floral' => ['flor', 'ramo'],
            'tema:asa' => ['asa'],
            'tema:super-herois' => ['batman', 'supermam', 'capitao america', 'exterminador'],
            'tema:sortidos' => ['sortido', 'sortidos'],
        ] as $slug => $terms) {
            foreach ($terms as $term) {
                if (str_contains(" $texto ", $term)) {
                    $slugs[] = $slug;
                    break;
                }
            }
        }

        return $slugs;
    }

    private function filtro(string $slug, string $label, string $tipo, ?string $parentSlug, int $sortOrder): Filtro
    {
        $parentId = $parentSlug ? Filtro::query()->where('slug', $parentSlug)->value('id') : null;

        // Só cria: o que o CMS renomeou, reordenou ou desativou não é refeito a cada deploy.
        return Filtro::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'label' => $label,
                'tipo' => $tipo,
                'parent_id' => $parentId,
                'sort_order' => $sortOrder,
                'is_active' => true,
            ]
        );
    }

    private function opcao(
        string $filtroSlug,
        string $slug,
        string $label,
        ?string $parentSlug = null,
        ?array $metadata = null,
        ?int $anoInicio = null,
        ?int $anoFim = null
    ): FiltroOpcao {
        $filtro = Filtro::query()->where('slug', $filtroSlug)->firstOrFail();
        $parentId = null;
        if ($parentSlug) {
            $parentQuery = FiltroOpcao::query()->where('slug', $parentSlug);

            if ($filtroSlug === 'modelo_moto') {
                $parentQuery->whereHas('Filtro', fn ($query) => $query->where('slug', 'marca_moto'));
            }

            $parentId = $parentQuery->value('id');
        }

        // Só cria (inclusive a opção que o admin desativou ou apagou pelo CMS: ela existe, então não volta).
        return FiltroOpcao::query()->firstOrCreate(
            [
                'filtro_id' => $filtro->id,
                'slug' => $slug,
            ],
            [
                'parent_id' => $parentId,
                'label' => $label,
                'valor' => $slug,
                'ano_inicio' => $anoInicio,
                'ano_fim' => $anoFim,
                'sort_order' => 0,
                'is_active' => true,
                'metadata' => $metadata,
            ]
        );
    }

    private function hexCor(string $cor): string
    {
        return [
            'preto' => '#111111',
            'branco' => '#ffffff',
            'vermelho' => '#d92828',
            'azul' => '#2367d1',
            'prata' => '#c0c0c0',
            'dourado' => '#d4af37',
            'bege' => '#d8c3a5',
            'rosa' => '#e875a5',
            'laranja' => '#f28c28',
            'verde' => '#2f9b56',
            'amarelo' => '#f2c94c',
        ][$cor];
    }
}
