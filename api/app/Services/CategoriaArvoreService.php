<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Foto;
use App\Models\Produto;
use App\Models\Segmento;
use App\Models\Usuario;
use App\Support\Variacoes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Serviço único de categorização (ADR 0022): a árvore de nós (`categorias`, todos os grupos) e `categoria_produto`
 * são a única fonte. Navegação, facetas e contagens do app, filtros de `/api/produtos`, site, brinde, recomendação,
 * segmento herdado e CRUD do CMS passam por aqui. A árvore inteira (~150 nós) vem numa query e descendentes/ancestrais
 * saem em PHP (MySQL 5.7: sem CTE recursiva).
 */
class CategoriaArvoreService
{
    /**
     * Facetas do catálogo do app: chave (contrato `filtros[chave][]=slug`) => [rótulo, grupo, depende de, tipo].
     * A ordem é a do drawer. `cor` não tem grupo: as opções vêm das variantes dos produtos (`cores()`).
     */
    public const FACETAS = [
        'tipo_produto' => ['Tipo de produto', 'tipo', null, 'catalogo'],
        'marca_moto' => ['Marca da moto', 'moto', null, 'moto'],
        'modelo_moto' => ['Modelo da moto', 'moto', 'marca_moto', 'moto'],
        'cilindrada' => ['Cilindrada', 'cilindrada', 'modelo_moto', 'moto'],
        // Ano depende do modelo (não da cilindrada): é o 3º nível da barra Marca › Modelo › Ano.
        'ano' => ['Ano', 'ano', 'modelo_moto', 'moto'],
        'cor' => ['Cor', null, null, 'visual'],
        'acabamento' => ['Acabamento', 'acabamento', null, 'visual'],
        'tema' => ['Tema', 'tema', null, 'visual'],
    ];

    /** Facetas da barra Marca › Modelo › Ano (fora do drawer de filtros). */
    public const BARRA = ['marca_moto', 'modelo_moto', 'ano'];

    private ?Collection $nos = null;

    private ?array $cores = null;

    /** @var array<string, Collection> nós de cada faceta, já ordenados (selecao() roda uma vez por aba da barra). */
    private array $porFaceta = [];

    /** @return Collection<int, Categoria> id => nó (todos os grupos, inclusive inativos; sem apagados) */
    public function nos(): Collection
    {
        return $this->nos ??= Categoria::withoutGlobalScope('grupo')->orderBy('ordem')->orderBy('title')->get()->keyBy('id');
    }

    public function esquecer(): void
    {
        $this->nos = null;
        $this->cores = null;
        $this->porFaceta = [];
    }

    /**
     * Cores das variantes (ADR 0022): slug => [label, hex, produtos (ids, inclusive inativos; sem apagados)], na ordem
     * do rótulo. Bicolor ("Branco/Preto", ver `Variacoes::coresDoNome`) entra nas duas cores. O slug é o `Str::slug`
     * do nome (o mesmo dos antigos nós de cor); rótulo e hex vêm de preferência de uma variante de cor única.
     * Resolvido em PHP numa leitura de `produtos.variantes`: filtro, facetas e contagens usam o mesmo mapa, sem
     * depender de JSON no banco (MySQL 5.7 de prod; SQLite dos testes não tem JSON_CONTAINS).
     *
     * @return array<string, array{label: string, hex: ?string, produtos: int[]}>
     */
    public function cores(): array
    {
        if ($this->cores !== null) {
            return $this->cores;
        }
        $cores = [];
        $deCorUnica = [];
        foreach (DB::table('produtos')->whereNull('deleted_at')->whereNotNull('variantes')->get(['id', 'variantes']) as $p) {
            foreach (Variacoes::limparVariantes(json_decode($p->variantes, true)) as $v) {
                $partes = $v['cor'] ? Variacoes::coresDoNome($v['cor']['nome']) : [];
                foreach ($partes as $i => $nome) {
                    $slug = Str::slug($nome);
                    if ($slug === '') {
                        continue;
                    }
                    $cores[$slug] ??= ['label' => $nome, 'hex' => null, 'produtos' => []];
                    $cores[$slug]['produtos'][(int) $p->id] = true;
                    $unica = count($partes) === 1;
                    // A bicolor guarda um hex só, o da 1ª cor; o de uma variante de cor única prevalece.
                    $hex = $i === 0 ? $v['cor']['hex'] : null;
                    if ($unica && ! isset($deCorUnica[$slug])) {
                        $deCorUnica[$slug] = true;
                        $cores[$slug]['label'] = $nome;
                        $cores[$slug]['hex'] = $hex ?? $cores[$slug]['hex'];
                    } elseif ($hex && $cores[$slug]['hex'] === null) {
                        $cores[$slug]['hex'] = $hex;
                    }
                }
            }
        }
        uasort($cores, fn ($a, $b) => self::chaveDeTitulo($a['label']) <=> self::chaveDeTitulo($b['label']));

        return $this->cores = array_map(fn ($c) => ['label' => $c['label'], 'hex' => $c['hex'], 'produtos' => array_keys($c['produtos'])], $cores);
    }

    /** Opção da faceta `cor` no formato das opções de nó (contrato do app; id sintético estável, negativo e em int32: cor não é nó). */
    private function opcaoDeCor(string $slug, array $cor): array
    {
        return [
            'id' => -(crc32('cor:'.$slug) & 0x7FFFFFFF), 'slug' => (string) $slug, 'label' => $cor['label'], 'value' => (string) $slug,
            'parent_slug' => null, 'ano_inicio' => null, 'ano_fim' => null,
            'metadata' => $cor['hex'] ? ['hex' => $cor['hex']] : null, 'children' => [],
        ];
    }

    /** @return int[] os ids + todos os descendentes (qualquer grupo). */
    public function descendentes(array $ids, bool $incluir = true): array
    {
        $porPai = $this->nos()->groupBy('parent_id');
        $achados = [];
        $fila = $ids;
        while ($fila) {
            $id = array_shift($fila);
            foreach ($porPai->get($id, []) as $filho) {
                if (! in_array($filho->id, $achados, true)) {
                    $achados[] = $filho->id;
                    $fila[] = $filho->id;
                }
            }
        }

        return array_values(array_unique($incluir ? array_merge($ids, $achados) : $achados));
    }

    /** @return int[] o nó + seus ancestrais (nó de baixo vale para os de cima, R3). */
    public function comAncestrais(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            for ($n = $this->nos()->get($id), $guarda = 0; $n && $guarda < 10; $n = $this->nos()->get($n->parent_id), $guarda++) {
                $out[$n->id] = $n->id;
            }
        }

        return array_values($out);
    }

    private function topo(?int $id): ?int
    {
        $n = $id ? $this->nos()->get($id) : null;
        for ($g = 0; $n && $n->parent_id && $this->nos()->has($n->parent_id) && $g < 10; $g++) {
            $n = $this->nos()[$n->parent_id];
        }

        return $n?->id;
    }

    // ------------------------------------------------------------------ nós dos grupos planos e de moto (CMS)

    /** Nó editável pelo CRUD de grupos (qualquer grupo != tipo). */
    public function noDeFiltro(int $id): ?Categoria
    {
        return Categoria::withoutGlobalScope('grupo')->where('grupo', '!=', Categoria::GRUPO_TIPO)->find($id);
    }

    /** @param  array<string, mixed>  $d  grupo, title, slug, parent_id, status_id, ordem, ano_inicio, ano_fim */
    public function criarNoDeFiltro(array $d): Categoria
    {
        $no = new Categoria;
        $no->forceFill([
            'grupo' => $d['grupo'], 'title' => $d['title'], 'slug' => $d['slug'], 'status_id' => $d['status_id'],
            'parent_id' => $d['parent_id'] ?? null,
            'ordem' => $d['ordem'] ?? ((int) Categoria::withoutGlobalScope('grupo')->where('grupo', $d['grupo'])->where('parent_id', $d['parent_id'] ?? null)->max('ordem') + 1),
            'metadata' => $this->metadataDoNo($d['grupo'], [], $d),
        ])->save();
        $this->esquecer();

        return $no->fresh();
    }

    /** Título, status, ordem e anos (slug e grupo são imutáveis: filtros salvos no app referenciam o slug). */
    public function atualizarNoDeFiltro(Categoria $no, array $d): Categoria
    {
        $no->forceFill(array_filter([
            'title' => $d['title'] ?? null, 'ordem' => $d['ordem'] ?? null, 'status_id' => $d['status_id'] ?? null,
        ], fn ($v) => $v !== null));
        $no->metadata = $this->metadataDoNo($no->grupo, $no->metadata ?? [], $d);
        $no->save();
        $this->esquecer();

        return $no->fresh();
    }

    public function excluirNoDeFiltro(Categoria $no): void
    {
        $no->delete();
        $this->esquecer();
    }

    /** ano_inicio/ano_fim (ano: os dois extremos são reescritos, dá para tirar um). */
    private function metadataDoNo(string $grupo, array $atual, array $d): ?array
    {
        if ($grupo === 'ano') {
            $atual['ano_inicio'] = isset($d['ano_inicio']) ? (int) $d['ano_inicio'] : null;
            $atual['ano_fim'] = isset($d['ano_fim']) ? (int) $d['ano_fim'] : null;
        }
        $atual = array_filter($atual, fn ($v) => $v !== null);

        return $atual ?: null;
    }

    // ------------------------------------------------------------------ produto <-> nós

    /**
     * Nós a que cada produto pertence, com ancestrais: tipo principal + vínculos de `categoria_produto`
     * (o `legado` não conta: é só a memória da subcategoria para o rollback).
     *
     * @param  int[]  $produtoIds
     * @return array<int, int[]> produto_id => ids
     */
    public function nosDosProdutos(array $produtoIds): array
    {
        $principal = Produto::query()->whereIn('id', $produtoIds)->pluck('categoria_id', 'id');
        $links = DB::table('categoria_produto')->whereIn('produto_id', $produtoIds)->where('origem', '!=', 'legado')
            ->get()->groupBy('produto_id');
        $out = [];
        foreach ($produtoIds as $pid) {
            $ids = $links->get($pid, collect())->pluck('categoria_id')->all();
            if ($principal->get($pid)) {
                $ids[] = $principal[$pid];
            }
            $out[$pid] = $this->comAncestrais($ids);
        }

        return $out;
    }

    /**
     * Nós do TIPO PRINCIPAL de cada produto, com ancestrais: brinde e recomendação por categoria (ADR 0022, Dúvida 6)
     * valem para a subárvore do nó. Inclui a subcategoria de origem (`legado`) para a regra que aponta para ela
     * continuar valendo depois do `--finalizar`.
     *
     * @param  int[]  $produtoIds
     * @return array<int, int[]> produto_id => ids
     */
    public function nosDoTipoPrincipal(array $produtoIds): array
    {
        $principal = Produto::withTrashed()->whereIn('id', $produtoIds)->pluck('categoria_id', 'id');
        $legado = DB::table('categoria_produto')->whereIn('produto_id', $produtoIds)->where('origem', 'legado')->get()->groupBy('produto_id');
        $out = [];
        foreach ($produtoIds as $pid) {
            $ids = $legado->get($pid, collect())->pluck('categoria_id')->push($principal->get($pid))->filter()->all();
            $out[$pid] = $this->comAncestrais($ids);
        }

        return $out;
    }

    /**
     * Define os nós do produto (além do tipo principal) em `categoria_produto`; nó de filtro leva os ancestrais.
     *
     * @param  int[]  $nosIds
     * @return int[] ids gravados (com ancestrais dos nós de filtro)
     */
    public function vincular(Produto $produto, array $nosIds): array
    {
        $nos = $this->nos();
        // O vínculo `legado` (subcategoria de origem) não é editável por aqui: ignorar o id evita colidir com a PK.
        $legado = DB::table('categoria_produto')->where('produto_id', $produto->id)->where('origem', '!=', 'manual')->pluck('categoria_id')->all();
        $ids = collect($nosIds)->unique()->filter(fn ($id) => $nos->has($id) && (int) $id !== (int) $produto->categoria_id && ! in_array((int) $id, $legado, true))->values()->all();
        // Ancestral: nó NOVO traz os seus; nó já vinculado preserva os que já tinha (reenviar o GET é no-op, e a marca não some).
        $atuais = DB::table('categoria_produto')->where('produto_id', $produto->id)->where('origem', 'manual')->pluck('categoria_id')->all();
        $ancestrais = array_merge($this->comAncestrais(array_diff($ids, $atuais)), array_intersect($this->comAncestrais($ids), $atuais));
        $filtroIds = array_values(array_filter(array_merge($ids, $ancestrais), fn ($id) => $nos->has($id) && $nos[$id]->grupo !== Categoria::GRUPO_TIPO));
        $tipos = array_values(array_filter($ids, fn ($id) => $nos[$id]->grupo === Categoria::GRUPO_TIPO));
        $grava = array_values(array_unique(array_merge($tipos, $filtroIds)));

        DB::transaction(function () use ($produto, $grava, $nos) {
            // Só os nós que o GET enxerga (não apagados): vínculo de nó apagado fica intacto, reenviar o GET é no-op.
            DB::table('categoria_produto')->where('produto_id', $produto->id)->where('origem', 'manual')->whereIn('categoria_id', $nos->keys())->delete();
            if ($grava) {
                DB::table('categoria_produto')->insertOrIgnore(array_map(fn ($id) => [
                    'categoria_id' => $id, 'produto_id' => $produto->id, 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now(),
                ], $grava));
            }
        });

        return $grava;
    }

    /**
     * Produtos distintos ligados ao nó (R7): tipo principal e `categoria_produto` (menos o vínculo `legado`). Produto
     * apagado não conta.
     */
    public function contarProdutos(Categoria $no): int
    {
        $ids = Produto::query()->where('categoria_id', $no->id)->pluck('id')
            ->merge(DB::table('categoria_produto')->where('categoria_id', $no->id)->where('origem', '!=', 'legado')->pluck('produto_id'));

        return Produto::query()->whereIn('id', $ids->unique()->values())->count();
    }

    /** Mensagem do 422 de exclusão (null = pode apagar): subcategoria da migração ou nó com produtos ligados. */
    public function travaDeExclusao(Categoria $no): ?string
    {
        if (isset($no->metadata['migracao_arvore']['ativa_antes']) || DB::table('categoria_produto')->where('categoria_id', $no->id)->where('origem', 'legado')->exists()) {
            return 'Esta subcategoria foi tratada pela migração da árvore e guarda a origem dos produtos (rollback): não pode ser apagada.';
        }
        $n = $this->contarProdutos($no);
        $tipo = $no->grupo === Categoria::GRUPO_TIPO;

        return $n ? ($tipo ? 'Esta categoria' : 'Este item').' tem '.$n.($n === 1 ? ' produto' : ' produtos').'. Mova '.($n === 1 ? 'o produto' : 'os produtos').' para '.($tipo ? 'outra categoria antes de apagá-la.' : 'outro item antes de apagá-lo.') : null;
    }

    // ------------------------------------------------------------------ segmento herdado (decisão 3)

    /** @return int[] segmentos vinculados a qualquer um dos nós. */
    public function segmentosDosNos(array $nosIds): array
    {
        return $nosIds ? DB::table('categoria_segmento')->whereIn('categoria_id', $nosIds)->pluck('segmento_id')->unique()->values()->all() : [];
    }

    /**
     * Produto herda os segmentos dos nós em que está (e dos ancestrais) e perde os que vieram de nós de que saiu.
     * Só mexe em vínculos `origem=categoria`: o manual nunca é removido por aqui.
     *
     * @param  int[]  $nosAntes  nós (com ancestrais) antes da mudança, de `nosDosProdutos()`
     */
    public function sincronizarSegmentos(Produto $produto, array $nosAntes = []): void
    {
        // Sem vínculo de segmento em nó nem herdado, não há o que sincronizar (caso de prod hoje).
        if (! DB::table('categoria_segmento')->exists() && ! DB::table('produto_segmento')->where('origem', 'categoria')->exists()) {
            return;
        }
        $this->esquecer();
        $agora = $this->nosDosProdutos([$produto->id])[$produto->id];
        $devidos = $this->segmentosDosNos($agora);

        // Só os que faltam: syncWithoutDetaching com atributos reescreveria a origem de um vínculo manual.
        $faltam = array_diff($devidos, DB::table('produto_segmento')->where('produto_id', $produto->id)->pluck('segmento_id')->all());
        if ($faltam) {
            $produto->Segmentos()->attach(array_fill_keys($faltam, ['origem' => 'categoria']));
        }
        $perdidos = array_diff($this->segmentosDosNos($nosAntes), $devidos);
        if ($perdidos) {
            DB::table('produto_segmento')->where('produto_id', $produto->id)->where('origem', 'categoria')
                ->whereIn('segmento_id', $perdidos)->delete();
        }
    }

    /** O nó exclusivo do segmento que cobre o produto (de onde vem o vínculo herdado), ou null. */
    public function noQueVincula(Segmento $segmento, int $produtoId): ?Categoria
    {
        return $segmento->categorias()->orderBy('title')->get()
            ->first(fn ($no) => $this->produtoIdsDoNo($no->id)->contains($produtoId));
    }

    /** Ids dos produtos do nó: tipo principal ou vínculo em qualquer nó da subárvore. */
    public function produtoIdsDoNo(int $noId): Collection
    {
        $ids = $this->descendentes([$noId]);

        return Produto::query()->where(fn ($q) => $q->whereIn('categoria_id', $ids)
            ->orWhereIn('id', DB::table('categoria_produto')->whereIn('categoria_id', $ids)->where('origem', '!=', 'legado')->select('produto_id')))
            ->pluck('id');
    }

    /** Vale para todos os descendentes e para quem já está no nó. @return int quantos produtos ganharam o segmento */
    public function vincularSegmento(Segmento $segmento, int $noId): int
    {
        return DB::transaction(function () use ($segmento, $noId) {
            DB::table('categoria_segmento')->insertOrIgnore(['categoria_id' => $noId, 'segmento_id' => $segmento->id, 'created_at' => now(), 'updated_at' => now()]);
            $ids = $this->produtoIdsDoNo($noId);
            $ja = DB::table('produto_segmento')->where('segmento_id', $segmento->id)->whereIn('produto_id', $ids)->pluck('produto_id');
            $novos = $ids->diff($ja)->values();
            $segmento->produtos()->syncWithoutDetaching($novos->mapWithKeys(fn ($id) => [$id => ['origem' => 'categoria']])->all());

            return $novos->count();
        });
    }

    /** Desfaz o vínculo; os produtos saem do segmento, menos os cobertos por outro nó do mesmo segmento ou vinculados à mão. */
    public function desvincularSegmento(Segmento $segmento, int $noId): void
    {
        DB::transaction(function () use ($segmento, $noId) {
            DB::table('categoria_segmento')->where('segmento_id', $segmento->id)->where('categoria_id', $noId)->delete();
            $cobertos = DB::table('categoria_segmento')->where('segmento_id', $segmento->id)->pluck('categoria_id')
                ->flatMap(fn ($outro) => $this->produtoIdsDoNo((int) $outro));
            DB::table('produto_segmento')->where('segmento_id', $segmento->id)->where('origem', 'categoria')
                ->whereIn('produto_id', $this->produtoIdsDoNo($noId)->diff($cobertos)->values())->delete();
        });
    }

    // ------------------------------------------------------------------ site (Blade)

    /** Menu do site: tipos ativos que não só agrupam filhas (ADR 0020). Lista tipo vazio, como sempre (R5 não vale no site). */
    public function menuDoSite(): Collection
    {
        return Categoria::ativo()->vitrine()->orderBy('title', 'asc')->get();
    }

    /** Carrossel do site: o tipo de 1º nível (marca/modelo vêm da árvore), com o gate 0015. */
    public function vitrineDoSite(?Usuario $cliente): Collection
    {
        // Thumb de reserva: um produto com foto por tipo (ofMany), não todos os produtos do tipo com todas as fotos.
        return Categoria::with(['Produto' => fn ($q) => $q->ofMany(['id' => 'min'], fn ($p) => $p->has('Fotos')), 'Produto.Fotos', 'Foto', 'Filhas.Foto'])
            ->ativo()
            ->whereNull('parent_id')
            ->visivelPara($cliente)
            ->get();
    }

    /** Ordena título como a collation `utf8mb4_unicode_ci` do legado ("Cb Twister" antes de "CBR 250"): sem caixa nem acento. */
    private static function chaveDeTitulo(string $titulo): string
    {
        return Str::lower(Str::ascii($titulo));
    }

    // ------------------------------------------------------------------ facetas, filtros e contagens (app, /api/produtos)

    /**
     * Produtos da categoria por id ou slug: ela + filhas ativas (ADR 0021), pelo tipo principal ou por vínculo em
     * `categoria_produto`: o "Também em" do CMS (`manual`) e os movidos pelo --finalizar (`legado`). Os ids são só
     * nós de tipo (escopo global), então nenhum vínculo de filtro entra aqui.
     */
    public function filtrarPorCategoria(Builder $query, ?int $id, ?string $slug): Builder
    {
        $raizes = collect();
        if ($id !== null) {
            $raizes->push($id);
        }
        if ($slug !== null) {
            $raizes = $raizes->merge(Categoria::where('slug', $slug)->pluck('id'));
        }
        $ids = Categoria::query()->whereIn('parent_id', $raizes)->ativo()->pluck('id')->merge($raizes)->all();

        return $query->where(fn ($q) => $q->whereIn('produtos.categoria_id', $ids)
            ->orWhereIn('produtos.id', DB::table('categoria_produto')->whereIn('categoria_id', $ids)->select('produto_id')));
    }

    /** Slugs dos tipos de 1º nível (inclui inativos: o onboarding não quebra por um tipo ainda vazio). */
    public function slugsDosTipos(): array
    {
        return Categoria::query()->whereNull('parent_id')->pluck('slug')->all();
    }

    /** Rótulo de uma opção de faceta (o mesmo do drawer: "Até 2017" no ano, o nome da cor); null se não existe. */
    public function rotuloDaOpcao(string $faceta, string $slug): ?string
    {
        if ($faceta === 'cor') {
            return $this->cores()[$slug]['label'] ?? null;
        }
        $no = isset(self::FACETAS[$faceta]) ? $this->nosDaFaceta($faceta)->firstWhere('slug', $slug) : null;

        return $no ? $this->rotulo($no) : null;
    }

    /** Nós candidatos da faceta (todos os status), na ordem do CMS. */
    private function nosDaFaceta(string $faceta): Collection
    {
        $grupo = self::FACETAS[$faceta][1];

        return $this->porFaceta[$faceta] ??= $this->nos()->filter(fn (Categoria $n) => $n->grupo === $grupo && match ($faceta) {
            'tipo_produto', 'marca_moto' => ! $n->parent_id,
            'modelo_moto' => (bool) $n->parent_id,
            default => true,
        })->sortBy([['ordem', 'asc'], fn ($a, $b) => self::chaveDeTitulo($a['title']) <=> self::chaveDeTitulo($b['title'])]);
    }

    /**
     * Seleção `filtros[faceta][]=slug` → ids por faceta (tipo: `produtos.categoria_id`; cor: ids de produto com a cor
     * numa variante, em `produtos`; demais: nós de `categoria_produto`).
     * OU dentro da faceta, E entre facetas. Faceta ou slug inexistente: 422; nó desativado existe mas não casa nada.
     * Ano casa por interseção de intervalos; marca "universal" também casa produto sem marca (a mesma regra da navegação).
     *
     * @return array<string, array{ids: int[], universal: bool, produtos?: int[]}>
     */
    public function selecao(mixed $filtros): array
    {
        if (! is_array($filtros)) {
            throw ValidationException::withMessages(['filtros' => 'Filtros devem ser enviados como objeto.']);
        }
        $out = [];
        foreach ($filtros as $faceta => $slugs) {
            $slugs = collect(Arr::wrap($slugs))->flatten()->filter(fn ($v) => is_string($v) || is_numeric($v))
                ->map(fn ($v) => (string) $v)->filter()->unique()->values()->all();
            if (! $slugs) {
                continue;
            }
            if (! isset(self::FACETAS[$faceta])) {
                throw ValidationException::withMessages(["filtros.$faceta" => 'Filtro inválido.']);
            }
            if ($faceta === 'cor') {
                $cores = $this->cores();
                if (array_diff($slugs, array_map('strval', array_keys($cores)))) {
                    throw ValidationException::withMessages(["filtros.$faceta" => 'Opção de filtro inválida.']);
                }
                $produtos = array_merge(...array_map(fn ($slug) => $cores[$slug]['produtos'], $slugs));
                $out[$faceta] = ['ids' => [], 'universal' => false, 'produtos' => array_values(array_unique($produtos))];

                continue;
            }
            $candidatos = $this->nosDaFaceta($faceta);
            if ($faceta === 'tipo_produto') {
                $raizes = $candidatos->where('status_id', 1)->whereIn('slug', $slugs);
                if ($raizes->pluck('slug')->unique()->count() !== count($slugs)) {
                    throw ValidationException::withMessages(["filtros.$faceta" => 'Opção de filtro inválida.']);
                }
                $ids = $raizes->keys()->merge($this->nos()->filter(fn ($n) => $n->status_id == 1 && $raizes->has($n->parent_id))->keys());
                $out[$faceta] = ['ids' => $ids->values()->all(), 'universal' => false];

                continue;
            }
            $existentes = $candidatos->whereIn('slug', $slugs);
            if ($existentes->pluck('slug')->unique()->count() !== count($slugs)) {
                throw ValidationException::withMessages(["filtros.$faceta" => 'Opção de filtro inválida.']);
            }
            $ativos = $existentes->where('status_id', 1);
            $ids = $faceta === 'ano' ? $this->anosQueCruzam($ativos) : $ativos->keys()->all();
            $out[$faceta] = ['ids' => $ids, 'universal' => $faceta === 'marca_moto' && $ativos->contains('slug', 'universal')];
        }

        return $out;
    }

    /** Nós de ano (qualquer status) cujo intervalo cruza algum dos escolhidos (extremo nulo = aberto). */
    private function anosQueCruzam(Collection $escolhidos): array
    {
        $faixa = fn (Categoria $n) => [$n->metadata['ano_inicio'] ?? null, $n->metadata['ano_fim'] ?? null];

        return $this->nos()->where('grupo', 'ano')->filter(function (Categoria $n) use ($escolhidos, $faixa) {
            [$pi, $pf] = $faixa($n);

            return $escolhidos->contains(function (Categoria $e) use ($pi, $pf, $faixa) {
                [$si, $sf] = $faixa($e);

                return ($sf === null || $pi === null || $pi <= $sf) && ($si === null || $pf === null || $pf >= $si);
            });
        })->keys()->all();
    }

    /** Aplica a seleção na query de produtos (`/api/produtos` e contagens). */
    public function aplicarFiltros(Builder $query, mixed $filtros): Builder
    {
        foreach ($this->selecao($filtros) as $faceta => $sel) {
            ['ids' => $ids, 'universal' => $universal] = $sel;
            if ($faceta === 'tipo_produto') {
                // Tipo principal ou "Também em" (vínculo não legado), como a página da categoria.
                $query->where(fn ($q) => $q->whereIn('produtos.categoria_id', $ids)->orWhereExists(fn ($b) => $b->selectRaw('1')->from('categoria_produto')
                    ->whereColumn('categoria_produto.produto_id', 'produtos.id')->where('categoria_produto.origem', '!=', 'legado')->whereIn('categoria_produto.categoria_id', $ids)));

                continue;
            }
            if ($faceta === 'cor') {
                $query->whereIn('produtos.id', $sel['produtos']);

                continue;
            }
            $vinculo = fn ($ids) => fn ($b) => $b->selectRaw('1')->from('categoria_produto')->whereColumn('categoria_produto.produto_id', 'produtos.id')
                ->where('categoria_produto.origem', '!=', 'legado')->whereIn('categoria_produto.categoria_id', $ids);
            $query->where(function ($q) use ($vinculo, $ids, $universal) {
                $q->whereExists($vinculo($ids));
                if ($universal) {
                    $q->orWhereNotExists($vinculo($this->nos()->where('grupo', 'moto')->keys()->all()));
                }
            });
        }

        return $query;
    }

    /** O produto (id, categoria_id + nós vinculados) casa a faceta? Mesma regra de `aplicarFiltros`, em memória. */
    private function casa(int $produtoId, int $categoriaId, array $nosDoProduto, string $faceta, array $sel): bool
    {
        if ($faceta === 'tipo_produto') {
            return in_array($categoriaId, $sel['ids'], true) || (bool) array_intersect($nosDoProduto, $sel['ids']);
        }
        if ($faceta === 'cor') {
            return in_array($produtoId, $sel['produtos'], true);
        }
        if (array_intersect($nosDoProduto, $sel['ids'])) {
            return true;
        }

        return $sel['universal'] && ! array_filter($nosDoProduto, fn ($id) => $this->nos()->get($id)?->grupo === 'moto');
    }

    /**
     * Definição das facetas do drawer do app: opções ativas com ao menos um produto vivo visível ao cliente
     * (`$todas`, admin: todas). Cilindrada traz `groups` (cilindrada × modelo com contagem).
     */
    public function facetas(?Usuario $cliente, bool $todas = false): array
    {
        $produtos = Produto::query()->vivo()->visivelPara($cliente)->get(['produtos.id', 'produtos.categoria_id']);
        $links = DB::table('categoria_produto')->whereIn('produto_id', $produtos->pluck('id'))->where('origem', '!=', 'legado')
            ->get(['produto_id', 'categoria_id'])->groupBy('produto_id')->map(fn ($l) => $l->pluck('categoria_id')->all());
        $comProduto = $links->flatten()->merge($produtos->pluck('categoria_id'))->flip();
        $nos = $this->nos();
        $i = 0;

        $visiveis = $produtos->pluck('id')->map(fn ($id) => (int) $id)->flip();

        return collect(self::FACETAS)->map(function ($def, $faceta) use ($todas, $comProduto, $nos, $produtos, $links, $visiveis, &$i) {
            [$label, , $dependeDe, $tipo] = $def;
            if ($faceta === 'cor') {
                $cores = array_filter($this->cores(), fn ($c) => $todas || array_filter($c['produtos'], fn ($id) => $visiveis->has($id)));

                return [
                    'id' => $i++, 'slug' => $faceta, 'label' => $label, 'tipo' => $tipo, 'parent_slug' => $dependeDe, 'depends_on' => $dependeDe,
                    'render_type' => 'color_swatch',
                    'options' => array_values(array_map(fn ($slug) => $this->opcaoDeCor($slug, $cores[$slug]), array_keys($cores))),
                    'groups' => [],
                ];
            }
            $opcoes = $this->nosDaFaceta($faceta)->filter(function (Categoria $n) use ($todas, $comProduto, $nos, $faceta) {
                if ($todas) {
                    return true;
                }
                if ($n->status_id != 1) {
                    return false;
                }

                // Tipo: ele ou uma filha ativa com produto.
                return $faceta === 'tipo_produto'
                    ? $comProduto->has($n->id) || $nos->contains(fn ($f) => (int) $f->parent_id === $n->id && $f->status_id == 1 && $comProduto->has($f->id))
                    : $comProduto->has($n->id);
            });
            if ($faceta === 'tipo_produto') {
                $opcoes = $opcoes->unique('slug');
            }

            return [
                'id' => $i++,
                'slug' => $faceta,
                'label' => $label,
                'tipo' => $tipo,
                'parent_slug' => $dependeDe,
                'depends_on' => $dependeDe,
                'render_type' => $faceta === 'ano' ? 'year_range' : 'default',
                'options' => $this->opcoesEmArvore($opcoes, $faceta),
                'groups' => $faceta === 'cilindrada' ? $this->gruposDeCilindrada($produtos, $links) : [],
            ];
        })->values()->all();
    }

    private function opcoesEmArvore(Collection $opcoes, string $faceta, ?int $paiId = null): array
    {
        $itens = $paiId === null ? $opcoes->filter(fn ($n) => ! $n->parent_id || ! $opcoes->has($n->parent_id)) : $opcoes->where('parent_id', $paiId);

        return $itens->map(fn (Categoria $n) => [
            'id' => $n->id,
            'slug' => $n->slug,
            'label' => $this->rotulo($n),
            'value' => (string) ($n->metadata['valor'] ?? $n->slug),
            'parent_slug' => $n->parent_id && $faceta !== 'tipo_produto' ? $this->nos()->get($n->parent_id)?->slug : null,
            'ano_inicio' => $n->metadata['ano_inicio'] ?? null,
            'ano_fim' => $n->metadata['ano_fim'] ?? null,
            'metadata' => null,
            'children' => $faceta === 'tipo_produto' ? [] : $this->opcoesEmArvore($opcoes, $faceta, $n->id),
        ])->values()->all();
    }

    /** Rótulo de ano a partir do intervalo ("Até 2017", "2018+", "2009 a 2010"); demais grupos: o título. */
    private function rotulo(Categoria $n): string
    {
        $i = $n->metadata['ano_inicio'] ?? null;
        $f = $n->metadata['ano_fim'] ?? null;

        return match (true) {
            $n->grupo !== 'ano' => $n->title,
            $i === null && $f !== null => "Até $f",
            $i !== null && $f === null => "$i+",
            $i !== null && $f !== null && $i !== $f => "$i a $f",
            default => $n->title,
        };
    }

    /** Cilindrada × modelo marcados no mesmo produto (vivo e visível), com contagem: "qual cilindrada é de qual modelo". */
    private function gruposDeCilindrada(Collection $produtos, Collection $links): array
    {
        $nos = $this->nos();
        $ativo = fn ($id, $grupo) => ($n = $nos->get($id)) && $n->grupo === $grupo && $n->status_id == 1;
        $pares = [];
        foreach ($produtos as $p) {
            $ids = $links->get($p->id, []);
            foreach (array_filter($ids, fn ($id) => $ativo($id, 'cilindrada')) as $c) {
                foreach (array_filter($ids, fn ($id) => $ativo($id, 'moto') && $nos[$id]->parent_id) as $m) {
                    $pares[$c][$m][$p->id] = true;
                }
            }
        }

        return collect($pares)->sortBy(fn ($_, $c) => self::chaveDeTitulo($nos[$c]->title))->map(fn ($modelos, $c) => [
            'id' => $c, 'slug' => $nos[$c]->slug, 'label' => $nos[$c]->title,
            'modelos' => collect($modelos)->sortBy(fn ($_, $m) => self::chaveDeTitulo($nos[$m]->title))->map(fn ($ps, $m) => [
                'id' => $m, 'slug' => $nos[$m]->slug, 'label' => $nos[$m]->title,
                'marca_slug' => $nos->get($nos[$m]->parent_id)?->slug, 'total' => count($ps),
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * Contagens ao vivo do drawer: total e amostra da seleção e, para cada opção ativa de cada faceta, quantos produtos
     * a seleção teria com aquela faceta trocada por ela. Base = vivos visíveis + categoria/busca/escopo da tela.
     */
    public function contagens(Builder $base, mixed $filtros, int $limite): array
    {
        $sel = $this->selecao($filtros);
        $marcados = collect(is_array($filtros) ? $filtros : [])->map(fn ($v) => array_map('strval', Arr::flatten(Arr::wrap($v))));
        $contar = $this->contador($base);

        $facetas = collect(self::FACETAS)->map(function ($def, $faceta) use ($sel, $contar, $marcados) {
            $opcao = function (string $slug, string $label) use ($faceta, $sel, $contar, $marcados) {
                $total = $contar(array_merge($sel, $this->selecao([$faceta => [$slug]])));

                return ['slug' => $slug, 'label' => $label, 'total' => $total,
                    'selected' => in_array($slug, $marcados->get($faceta, []), true), 'disabled' => $total === 0];
            };
            if ($faceta === 'cor') {
                return ['slug' => $faceta, 'label' => $def[0],
                    'options' => array_map(fn ($slug) => $opcao((string) $slug, $this->cores()[$slug]['label']), array_keys($this->cores()))];
            }
            $opcoes = $this->nosDaFaceta($faceta)->where('status_id', 1);
            if ($faceta === 'tipo_produto') {
                $opcoes = $opcoes->unique('slug');
            }

            return [
                'slug' => $faceta,
                'label' => $def[0],
                'options' => $opcoes->map(fn (Categoria $n) => $opcao($n->slug, $this->rotulo($n)))->values()->all(),
            ];
        })->values()->all();

        $query = $this->aplicarFiltros(clone $base, $filtros);

        return [
            'total' => (clone $query)->count(),
            'produtos' => $query->orderBy('title')->limit($limite)->get(),
            'filtros' => $facetas,
        ];
    }

    /** Conta, em memória, quantos produtos da base casam uma seleção (saída de `selecao`): uma query só para N contagens. */
    private function contador(Builder $base): \Closure
    {
        // A barra conta uma vez por aba: índice em arrays (isset), sem hidratar modelos. Mesma regra do casa().
        $produtos = (clone $base)->setEagerLoads([])->toBase()->get(['produtos.id', 'produtos.categoria_id']);
        $nos = [];
        foreach (DB::table('categoria_produto')->whereIn('produto_id', $produtos->pluck('id'))->where('origem', '!=', 'legado')
            ->get(['produto_id', 'categoria_id']) as $l) {
            $nos[(int) $l->produto_id][] = (int) $l->categoria_id;
        }
        $motos = $this->nos()->filter(fn (Categoria $n) => $n->grupo === 'moto')->keys()->flip()->all();
        $idx = $produtos->map(function ($p) use ($nos, $motos) {
            $meus = $nos[(int) $p->id] ?? [];

            return [(int) $p->id, (int) $p->categoria_id, $meus, (bool) array_filter($meus, fn ($id) => isset($motos[$id]))];
        })->all();

        return function (array $sel) use ($idx) {
            $sel = array_map(fn ($s) => ['ids' => array_flip($s['ids']), 'universal' => $s['universal'], 'produtos' => array_flip($s['produtos'] ?? [])], $sel);
            $n = 0;
            foreach ($idx as [$id, $tipo, $meus, $temMoto]) {
                foreach ($sel as $faceta => $s) {
                    $casa = match ($faceta) {
                        'tipo_produto' => isset($s['ids'][$tipo]) || self::algum($meus, $s['ids']),
                        'cor' => isset($s['produtos'][$id]),
                        default => self::algum($meus, $s['ids']) || ($s['universal'] && ! $temMoto),
                    };
                    if (! $casa) {
                        continue 2;
                    }
                }
                $n++;
            }

            return $n;
        };
    }

    /** Algum dos ids está no conjunto (`array_flip`)? */
    private static function algum(array $ids, array $conjunto): bool
    {
        foreach ($ids as $id) {
            if (isset($conjunto[$id])) {
                return true;
            }
        }

        return false;
    }

    /** Facetas que dependem de `$faceta`, em cascata (marca → modelo → cilindrada, ano). */
    public static function abaixo(string $faceta): array
    {
        $out = [];
        foreach (self::FACETAS as $f => [, , $pai]) {
            if ($pai !== null && ($pai === $faceta || in_array($pai, $out, true))) {
                $out[] = $f;
            }
        }

        return $out;
    }

    /**
     * Barra Marca › Modelo › Ano (categorização v2): uma linha por nível, a seguinte só com um item escolhido na anterior.
     * Cada aba conta a seleção atual com aquele nível trocado e os de baixo limpos; só entra aba com produto (ou a ativa).
     * `filtros_extras`: há cilindrada, cor, acabamento ou tema com produto, ou seja, o botão Filtros tem o que mostrar.
     *
     * @param  array<string, string[]>  $filtros  seleção já validada (`filtros[faceta][]=slug`)
     * @return array{linhas: array, caminho: array, filtros_extras: bool}
     */
    public function barra(Builder $base, array $filtros): array
    {
        $contar = $this->contador($base);
        $total = fn (array $f) => $contar($this->selecao($f));
        $linhas = [];
        $caminho = [];
        foreach (array_combine(self::BARRA, ['Marca', 'Modelo', 'Ano']) as $faceta => $rotulo) {
            $pai = self::FACETAS[$faceta][2];
            if ($pai && count($filtros[$pai] ?? []) !== 1) {
                break;
            }
            $sem = Arr::except($filtros, [$faceta, ...self::abaixo($faceta)]);
            $escolhido = count($filtros[$faceta] ?? []) === 1 ? $filtros[$faceta][0] : null;
            $nos = $this->nosDaFaceta($faceta)->where('status_id', 1)
                ->filter(fn (Categoria $n) => $faceta !== 'modelo_moto' || $this->nos()->get($n->parent_id)?->slug === $filtros['marca_moto'][0]);
            $opcoes = $nos->map(fn (Categoria $n) => ['slug' => $n->slug, 'label' => $this->rotulo($n), 'total' => $total($sem + [$faceta => [$n->slug]]), 'ativo' => $n->slug === $escolhido])
                ->filter(fn ($o) => $o['total'] > 0 || $o['ativo'])->unique('slug')->values()->all();
            if (! $opcoes) {
                break;
            }
            if ($escolhido) {
                $caminho[] = ['faceta' => $faceta, 'slug' => $escolhido, 'label' => collect($opcoes)->firstWhere('slug', $escolhido)['label']];
            }
            // Uma opção só além de "Todas" não é escolha: a linha some (o caminho segue levando de volta, se escolhida).
            if (count($opcoes) === 1) {
                continue;
            }
            $linhas[] = ['faceta' => $faceta, 'rotulo' => $rotulo, 'opcoes' => [
                ['slug' => null, 'label' => $faceta === 'marca_moto' ? 'Todas' : 'Todos', 'total' => $total($sem), 'ativo' => empty($filtros[$faceta])],
                ...$opcoes,
            ]];
        }
        $extras = collect(['cilindrada', 'cor', 'acabamento', 'tema'])->contains(function ($faceta) use ($filtros, $total) {
            $pai = self::FACETAS[$faceta][2];
            if ($pai && empty($filtros[$pai])) {
                return false;
            }
            $slugs = $faceta === 'cor' ? array_keys($this->cores()) : $this->nosDaFaceta($faceta)->where('status_id', 1)->pluck('slug')->all();

            return ! empty($filtros[$faceta]) || collect($slugs)->contains(fn ($s) => $total([$faceta => [(string) $s]] + $filtros) > 0);
        });

        return ['linhas' => $linhas, 'caminho' => $caminho, 'filtros_extras' => $extras];
    }

    // ------------------------------------------------------------------ navegação Tipo > Marca > Modelo

    /**
     * Caminhos (tipo, marca, modelo) de cada produto, derivados das marcações: com modelo, o produto aparece em todos
     * os modelos marcados (marca = a do modelo, então "Honda + Universal com modelo" fica só no modelo); sem modelo,
     * nas marcas marcadas; sem marca, em "Universal". Produto sem tipo ativo ou com nó inativo não gera caminho.
     *
     * @param  Collection<int, Produto>|null  $produtos  default: os vivos visíveis ao cliente
     * @return array<int, array<int, array{0:int, 1:?int, 2:?int}>> produto_id => caminhos
     */
    public function caminhos(?Usuario $cliente, ?Collection $produtos = null): array
    {
        $nos = $this->nos();
        $produtos ??= Produto::query()->vivo()->visivelPara($cliente)->get(['produtos.id', 'produtos.categoria_id']);
        $links = DB::table('categoria_produto')->whereIn('produto_id', $produtos->pluck('id'))->where('origem', '!=', 'legado')
            ->get()->groupBy('produto_id');
        $universal = $nos->first(fn ($n) => $n->grupo === 'moto' && ! $n->parent_id && $n->slug === 'universal' && $n->status_id == 1);
        $vivo = fn ($id) => ($n = $nos->get($id)) && $n->status_id == 1;
        $out = [];

        foreach ($produtos as $p) {
            $marcados = $links->get($p->id, collect())->pluck('categoria_id')->filter($vivo)->map(fn ($id) => $nos[$id]);
            $tipos = $marcados->filter(fn ($n) => $n->grupo === Categoria::GRUPO_TIPO)->pluck('id')->push($p->categoria_id)
                ->map(fn ($id) => $this->topo($id))->filter($vivo)->unique()->values();
            $moto = $marcados->filter(fn ($n) => $n->grupo === 'moto');
            $modelos = $moto->filter(fn ($n) => $n->parent_id)->filter(fn ($n) => $vivo($n->parent_id));
            if ($modelos->isNotEmpty()) {
                $folhas = $modelos->map(fn ($n) => [$n->parent_id, $n->id]);
            } else {
                $marcas = $moto->filter(fn ($n) => ! $n->parent_id);
                $folhas = $marcas->isNotEmpty() ? $marcas->map(fn ($n) => [$n->id, null]) : collect($universal ? [[$universal->id, null]] : [[null, null]]);
            }
            foreach ($tipos as $tipoId) {
                foreach ($folhas as [$marcaId, $modeloId]) {
                    $out[$p->id][] = [$tipoId, $marcaId, $modeloId];
                }
            }
        }

        return $out;
    }

    /** Árvore Tipo > Marca > Modelo com contagem de produtos distintos, só do que o cliente vê (R5: sem produto, não aparece). */
    public function navegacao(?Usuario $cliente): array
    {
        $arv = [];
        foreach ($this->caminhos($cliente) as $pid => $caminhos) {
            foreach ($caminhos as [$t, $m, $mo]) {
                $arv[$t]['p'][$pid] = true;
                if ($m) {
                    $arv[$t]['m'][$m]['p'][$pid] = true;
                }
                if ($mo) {
                    $arv[$t]['m'][$m]['mo'][$mo][$pid] = true;
                }
            }
        }
        $no = fn ($id, $extra) => ['id' => $id, 'slug' => $this->nos()[$id]->slug, 'title' => $this->nos()[$id]->title, 'ordem' => (int) $this->nos()[$id]->ordem] + $extra;
        $ordenar = fn (array $itens) => collect($itens)->sortBy([['ordem', 'asc'], fn ($a, $b) => self::chaveDeTitulo($a['title']) <=> self::chaveDeTitulo($b['title'])])->values()->map(fn ($i) => array_diff_key($i, ['ordem' => 1]))->all();

        return $ordenar(array_map(fn ($t, $d) => $no($t, [
            'produtos' => count($d['p']),
            'marcas' => $ordenar(array_map(fn ($m, $md) => $no($m, [
                'produtos' => count($md['p']),
                'modelos' => $ordenar(array_map(fn ($mo, $ps) => $no($mo, ['produtos' => count($ps)]), array_keys($md['mo'] ?? []), $md['mo'] ?? [])),
            ]), array_keys($d['m'] ?? []), $d['m'] ?? [])),
        ]), array_keys($arv), $arv));
    }

    /**
     * Ids dos produtos de um nó, pela mesma derivação da navegação nos nós tipo/marca/modelo (a contagem da árvore
     * bate com a lista) e por vínculo (com descendentes) nos demais grupos. `$tipoId` restringe o caminho.
     *
     * @return int[]
     */
    public function produtoIdsNavegacao(Categoria $no, ?Usuario $cliente, ?int $tipoId = null): array
    {
        // Subcategoria (tipo com pai) e demais grupos: produtos da subárvore. A derivação Tipo > Marca > Modelo só vale da raiz do tipo para baixo.
        if (! in_array($no->grupo, [Categoria::GRUPO_TIPO, 'moto'], true) || ($no->grupo === Categoria::GRUPO_TIPO && $no->parent_id)) {
            return $this->produtoIdsDoNo($no->id)->all();
        }
        $achados = [];
        foreach ($this->caminhos($cliente) as $pid => $caminhos) {
            foreach ($caminhos as [$t, $m, $mo]) {
                $casa = match (true) {
                    $no->grupo === Categoria::GRUPO_TIPO => $t === $no->id,
                    $no->parent_id === null => $m === $no->id,
                    default => $mo === $no->id,
                };
                if ($casa && ($tipoId === null || $t === $tipoId)) {
                    $achados[$pid] = $pid;
                }
            }
        }

        return array_values($achados);
    }

    /**
     * Árvore do admin (todos os nós, ativos ou não) com a explicação de visibilidade (T3): quantos produtos, quantos
     * exclusivos, de quais segmentos, e se um visitante vê algum.
     *
     * @return array<int, array<string, mixed>> lista plana ordenada; o cliente monta o aninhamento por `parent_id`
     */
    public function nosParaAdmin(?string $grupo = null): array
    {
        $nos = $this->nos()->when($grupo, fn ($c) => $c->where('grupo', $grupo));
        $produtos = Produto::query()->get(['id', 'status_id']);
        $porProduto = $this->nosDosProdutos($produtos->pluck('id')->all());
        $segPorProduto = DB::table('produto_segmento')->get()->groupBy('produto_id')->map(fn ($l) => $l->pluck('segmento_id')->all());
        $nomes = Segmento::query()->pluck('nome', 'id');
        $fotos = Foto::query()->where('foto_type', Categoria::class)->whereIn('foto_id', $nos->keys())->get()->keyBy('foto_id');
        $porNo = [];
        foreach ($produtos as $p) {
            foreach ($porProduto[$p->id] as $noId) {
                $porNo[$noId][] = $p;
            }
        }

        return $nos->map(function (Categoria $n) use ($porNo, $segPorProduto, $nomes, $fotos) {
            $ps = collect($porNo[$n->id] ?? [])->where('status_id', 1);
            $excl = $ps->filter(fn ($p) => ! empty($segPorProduto[$p->id] ?? []));
            $segIds = $excl->flatMap(fn ($p) => $segPorProduto[$p->id])->unique()->values();
            $todos = $ps->isNotEmpty() && $excl->count() === $ps->count();

            return [
                'id' => $n->id, 'parent_id' => $n->parent_id, 'grupo' => $n->grupo, 'slug' => $n->slug, 'title' => $n->title,
                'status_id' => $n->status_id, 'ordem' => $n->ordem, 'metadata' => $n->metadata, 'legado_ref' => $n->legado_ref,
                'segmento_ids' => $this->segmentosDosNos([$n->id]),
                'foto' => isset($fotos[$n->id]) ? ['id' => $fotos[$n->id]->id, 'url' => $fotos[$n->id]->url] : null,
                'visibilidade' => [
                    'produtos' => $ps->count(),
                    'exclusivos' => $excl->count(),
                    'visivel_para_visitante' => $ps->isEmpty() || $excl->count() < $ps->count(),
                    'segmentos' => $segIds->map(fn ($id) => ['id' => $id, 'nome' => $nomes[$id] ?? null])->all(),
                    'motivo' => $todos
                        ? $ps->count().' '.($ps->count() === 1 ? 'produto, exclusivo' : 'produtos, todos exclusivos').' de '.$segIds->map(fn ($id) => $nomes[$id] ?? "segmento $id")->implode(', ')
                        : null,
                ],
            ];
        })->values()->all();
    }
}
