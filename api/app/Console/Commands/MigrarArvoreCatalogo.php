<?php

namespace App\Console\Commands;

use App\Models\Categoria;
use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use App\Models\Segmento;
use App\Services\CategoriaArvoreService;
use App\Services\FiltroQueryBuilder;
use App\Services\FiltroService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Migração do catálogo para a árvore Tipo > Marca > Modelo (ADR 0022, fase 3a; fonte: docs/depara-categorias.md).
 *
 *  - sem flags de modo (`--force`): só ESPELHA (nós e `categoria_produto`), cria Honda > CBR 250 e o ano "2018 a 2024".
 *    Não muda `produtos.categoria_id` nem desativa nada: o app antigo e o site ficam idênticos.
 *  - `--finalizar`: o passo posterior (só com ok do PO): move os produtos das 23 subcategorias para o tipo-pai e as
 *    DESATIVA (nunca apaga). Exige a migração aplicada.
 *  - `--rollback` desfaz a migração; `--finalizar --rollback` desfaz só o finalizar.
 * Idempotente; `--dry-run` executa tudo numa transação e desfaz. Runbook: docs/migracao-arvore-runbook.md.
 */
class MigrarArvoreCatalogo extends Command
{
    protected $signature = 'catalogo:migrar-arvore
        {--dry-run : Executa tudo numa transação e desfaz: imprime plano e contagens, não escreve}
        {--finalizar : Passo posterior (ok do PO): move os produtos das subcategorias para o tipo-pai e desativa as subcategorias}
        {--rollback : Desfaz a migração (ou, com --finalizar, só o finalizar)}
        {--aceitar-ignoradas : Segue mesmo com subcategorias fora do de-para (elas não são tocadas)}
        {--force : Obrigatório para escrever de verdade (sem --dry-run)}';

    protected $description = 'Migra o catálogo para a árvore Tipo > Marca > Modelo conforme o de-para (idempotente; use --dry-run primeiro)';

    /** As 23 subcategorias do de-para (título normalizado). Só elas são tocadas; qualquer outra é listada e ignorada. */
    public const SUBCATEGORIAS = [
        'ADESIVO PROTETOR BIZ 18/24', 'ADESIVO PROTETOR BIZ 25/26', 'ADESIVO PROTETOR BIZ 125 4PÇ ATÉ 2017',
        'ADESIVO PROTETOR BIZ 125 09/10', 'ADESIVO PROTETOR BIZ 100/125 2PÇ ATÉ 2017', 'ADESIVO PROT. POP 110I',
        'ADESIVO PROTETOR BIZ 100 2007', 'ADESIVO PROTETOR BIZ 125 2008',
        'ADESIVO PROT. TANK MOD. GRAVATA', 'ADESIVO PROT. TANK G 160/CBR 250', 'ADESIVO PROT. TANK BROS 160/XRE 190',
        'ADESIVO PROT. TANK CB250/TWIST PERS.', 'ADESIVO PROT. TANK BROS 150', 'ADESIVO PROT. TANK TITAN 150',
        'CAPA BANCO MOD ORIGINAL', 'CAPA DE BANCO PERSONALIZADA', 'CAPA BANCO BEJE', 'CAPA BANCO VERMELHA',
        'ADESIVOS DIVERSOS', 'CARTEIRA P/ DOCUMENTOS', 'ADESIVOS DE RODA', 'PRODUTOS VARIADOS', 'COLETE INFANTIL',
    ];

    /** Nome com que a subcategoria "BIZ 25/26" aparece no baseline (snapshot mais antigo que o de-para de prod). */
    private const APELIDOS = ['ADESIVO PROTETOR BIZ 2025' => 'ADESIVO PROTETOR BIZ 25/26'];

    private const TITULO_BIZ_1824 = 'ADESIVO PROTETOR BIZ 18/24';

    private const TITULO_CBR = 'ADESIVO PROT. TANK G 160/CBR 250';

    private CategoriaArvoreService $arvore;

    /** @var string[] */
    private array $plano = [];

    /** @var string[] subcategorias fora do de-para (ignoradas) */
    private array $ignoradas = [];

    /** @var int[] produtos da subcategoria BIZ 18/24: o único conjunto que pode ganhar produtos nos filtros de ano */
    private array $idsBiz = [];

    /** @var int[] produtos da subcategoria G160/CBR 250: o único conjunto que pode ganhar o modelo CBR 250 */
    private array $idsCbr = [];

    public function handle(CategoriaArvoreService $arvore): int
    {
        $this->arvore = $arvore;
        $dry = (bool) $this->option('dry-run');
        $finalizar = (bool) $this->option('finalizar');
        $rollback = (bool) $this->option('rollback');
        if (! $dry && ! $this->option('force')) {
            $this->error('Escrever de verdade exige --force (depois do backup e do ok do PO). Use --dry-run para ver o plano.');

            return self::FAILURE;
        }
        if (! Filtro::query()->where('slug', 'marca_moto')->exists()) {
            $this->error('Filtros de moto não encontrados (rode o FiltroSeeder antes).');

            return self::FAILURE;
        }
        if ($finalizar && ! $rollback && ! $arvore->estado(CategoriaArvoreService::ESTADO_MIGRADA)) {
            $this->error('O --finalizar exige a migração aplicada (rode antes: catalogo:migrar-arvore --force).');

            return self::FAILURE;
        }
        if (! $finalizar && $rollback && $arvore->estado(CategoriaArvoreService::ESTADO_FINALIZADA)) {
            $this->error('Há um --finalizar aplicado: desfaça-o primeiro (--finalizar --rollback).');

            return self::FAILURE;
        }

        $this->info(($dry ? '== DRY-RUN: nada será gravado ==' : '== EXECUÇÃO REAL ==').($finalizar ? ' [finalizar]' : '').($rollback ? ' [rollback]' : ''));
        $antes = $this->contagens();
        $snapAntes = $this->snapshot();
        $this->imprimir('Antes', $antes);

        DB::beginTransaction();
        try {
            match (true) {
                $finalizar && $rollback => $this->desfazerFinalizar(),
                $finalizar => $this->finalizar(),
                $rollback => $this->reverter(),
                default => $this->migrar(),
            };
            $this->arvore->esquecer();
            $depois = $this->contagens();
            $snapDepois = $this->snapshot();
            // Rollback da migração desfaz CBR 250/ano de propósito: só compara visíveis, tipo e segmentos.
            $falhas = $this->verificar($antes, $depois, $rollback && ! $finalizar ? [] : $snapAntes, $snapDepois, permitirAmpliarAno: ! $finalizar && ! $rollback, estrito: $finalizar || ! $rollback);
            if ($this->ignoradas && ! $this->option('aceitar-ignoradas') && ! $rollback) {
                $msg = 'subcategorias fora do de-para (use --aceitar-ignoradas se for intencional): '.implode(', ', $this->ignoradas);
                if ($dry) {
                    $this->warn("ATENÇÃO: o --force vai FALHAR por $msg");
                } else {
                    $falhas[] = $msg;
                }
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->line('');
        $this->info('Plano / ações:');
        foreach ($this->plano as $linha) {
            $this->line(' - '.$linha);
        }
        $this->imprimir('Depois', $depois);

        if ($falhas) {
            DB::rollBack();
            $this->error('VERIFICAÇÃO FALHOU (transação desfeita, nada gravado):');
            foreach ($falhas as $f) {
                $this->error(' * '.$f);
            }

            return self::FAILURE;
        }

        $dry ? DB::rollBack() : DB::commit();
        $this->info($dry ? 'Dry-run concluído e verificado; nada foi gravado.' : 'Concluído e verificado.');

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ migrar (espelho; não move nem desativa nada)

    private function migrar(): void
    {
        $espelho = $this->arvore->sincronizarEspelho();
        $this->plano[] = "espelho dos filtros nos nós: {$espelho['nos_criados']} nós novos, +{$espelho['vinculos_criados']}/-{$espelho['vinculos_removidos']} vínculos";

        [$cbr, $ano2024, $ano2022, $criadas] = $this->entidadesNovas();
        $conhecidas = $this->subcategoriasDoDePara();

        foreach ($conhecidas as $sub) {
            $titulo = $this->norm($sub->title);
            if ($titulo !== self::TITULO_CBR && $titulo !== self::TITULO_BIZ_1824) {
                continue;
            }
            $ids = $this->idsDaSubcategoria($sub);
            if ($titulo === self::TITULO_CBR) {
                $this->idsCbr = $ids->all();
                DB::table('produto_filtro_opcoes')->insertOrIgnore($ids->map(fn ($id) => ['produto_id' => $id, 'filtro_opcao_id' => $cbr->id])->all());
                $this->plano[] = "\"{$sub->title}\": + modelo CBR 250 em {$ids->count()} produtos (mantém Cb Twister e Titan)";
            }
            if ($titulo === self::TITULO_BIZ_1824) {
                $this->idsBiz = $ids->all();
                if ($ano2022) {
                    $tinham = DB::table('produto_filtro_opcoes')->where('filtro_opcao_id', $ano2022->id)->whereIn('produto_id', $ids)->pluck('produto_id');
                    DB::table('produto_filtro_opcoes')->where('filtro_opcao_id', $ano2022->id)->whereIn('produto_id', $tinham)->delete();
                    DB::table('produto_filtro_opcoes')->insertOrIgnore($ids->map(fn ($id) => ['produto_id' => $id, 'filtro_opcao_id' => $ano2024->id])->all());
                    $this->registrarTroca($ano2024, $ano2022->id, $tinham->all());
                    $this->plano[] = "\"{$sub->title}\": ano 2018 a 2022 -> 2018 a 2024 em {$ids->count()} produtos ({$tinham->count()} tinham 2018 a 2022)";
                }
            }
        }

        $this->arvore->esquecer();
        $this->arvore->sincronizarEspelho();
        $this->marcarEntidadesNovas($criadas);
        $this->arvore->marcarEstado(CategoriaArvoreService::ESTADO_MIGRADA);
        $this->plano[] = 'nenhuma subcategoria foi desativada e nenhum produto mudou de categoria (isso é o --finalizar)';
        $this->dependenciasDasSubcategorias($conhecidas);
    }

    /** @return \Illuminate\Support\Collection<int, Categoria> as subcategorias do de-para; as demais ficam em $this->ignoradas */
    private function subcategoriasDoDePara()
    {
        $subs = Categoria::query()->whereNotNull('parent_id')->get();
        $conhecidas = $subs->filter(fn ($c) => in_array($this->norm($c->title), self::SUBCATEGORIAS, true));
        foreach ($subs->diff($conhecidas) as $c) {
            $this->ignoradas[] = "#{$c->id} \"{$c->title}\"";
            $this->plano[] = "IGNORADA (fora do de-para): subcategoria #{$c->id} \"{$c->title}\"";
        }
        foreach (array_diff(self::SUBCATEGORIAS, $conhecidas->map(fn ($c) => $this->norm($c->title))->all()) as $falta) {
            $this->plano[] = "não encontrada neste banco: \"$falta\"";
        }

        return $conhecidas;
    }

    private function idsDaSubcategoria(Categoria $sub)
    {
        return Produto::query()->where('categoria_id', $sub->id)->pluck('id')
            ->merge(DB::table('categoria_produto')->where('categoria_id', $sub->id)->where('origem', 'legado')->pluck('produto_id'))->unique()->values();
    }

    /** @return array{0: FiltroOpcao, 1: FiltroOpcao, 2: ?FiltroOpcao, 3: FiltroOpcao[]} CBR 250, 2018 a 2024, 2018 a 2022, as criadas agora */
    private function entidadesNovas(): array
    {
        $honda = FiltroOpcao::query()->where('slug', 'honda')->whereHas('Filtro', fn ($q) => $q->where('slug', 'marca_moto'))->first();
        $modelo = Filtro::where('slug', 'modelo_moto')->firstOrFail();
        $ano = Filtro::where('slug', 'ano')->firstOrFail();
        abort_if(! $honda, 500, 'Marca Honda não encontrada.');
        $criadas = [];

        $cbr = FiltroOpcao::query()->firstOrNew(['filtro_id' => $modelo->id, 'slug' => 'cbr-250']);
        $novoCbr = ! $cbr->exists;
        $this->reativarSeNova($cbr);
        if ($novoCbr) {
            $cbr->fill(['label' => 'CBR 250', 'valor' => 'cbr-250', 'parent_id' => $honda->id, 'is_active' => true,
                'sort_order' => (int) FiltroOpcao::where('filtro_id', $modelo->id)->max('sort_order') + 1])->save();
            $criadas[] = $cbr;
        }

        $a24 = FiltroOpcao::query()->firstOrNew(['filtro_id' => $ano->id, 'slug' => '2018-2024']);
        $novoAno = ! $a24->exists;
        $this->reativarSeNova($a24);
        if ($novoAno) {
            $a24->fill(['label' => '2018 a 2024', 'valor' => '2018-2024', 'ano_inicio' => 2018, 'ano_fim' => 2024, 'is_active' => true,
                'sort_order' => (int) FiltroOpcao::where('filtro_id', $ano->id)->max('sort_order') + 1])->save();
            $criadas[] = $a24;
        }

        $this->plano[] = ($novoCbr ? 'cria' : 'já existe').' modelo Honda > CBR 250; '.($novoAno ? 'cria' : 'já existe').' ano "2018 a 2024"';

        return [$cbr, $a24, FiltroOpcao::where('filtro_id', $ano->id)->where('slug', '2018-2022')->first(), $criadas];
    }

    /** Migrar de novo depois do rollback: a opção que este comando criou e o rollback desativou volta a valer. */
    private function reativarSeNova(FiltroOpcao $o): void
    {
        if (! $o->exists || $o->is_active) {
            return;
        }
        $no = Categoria::withoutGlobalScope('grupo')->where('legado_ref', 'filtro_opcao:'.$o->id)->first();
        if ($no && ! empty($no->metadata['migracao_arvore']['nova'])) {
            $o->forceFill(['is_active' => true])->save();
            $this->plano[] = "reativa a opção \"{$o->label}\" (desativada por um rollback anterior)";
        }
    }

    /** Guarda no nó do ano novo de quais produtos ele tomou o lugar (o rollback devolve). */
    private function registrarTroca(FiltroOpcao $novo, int $deOpcaoId, array $produtoIds): void
    {
        $this->arvore->sincronizarEspelho();
        $no = Categoria::withoutGlobalScope('grupo')->where('legado_ref', 'filtro_opcao:'.$novo->id)->first();
        $m = $no->metadata ?? [];
        $m['migracao_arvore'] = ['nova' => true, 'troca' => ['de_opcao_id' => $deOpcaoId, 'produtos' => array_values(array_unique(array_merge($m['migracao_arvore']['troca']['produtos'] ?? [], $produtoIds)))]];
        $no->forceFill(['metadata' => $m])->save();
    }

    /** Só as opções que ESTE comando criou: uma opção que já existia nunca é marcada (o rollback não a desativaria). */
    private function marcarEntidadesNovas(array $opcoes): void
    {
        foreach ($opcoes as $o) {
            $no = Categoria::withoutGlobalScope('grupo')->where('legado_ref', 'filtro_opcao:'.$o->id)->first();
            if ($no && empty($no->metadata['migracao_arvore']['nova'])) {
                $m = $no->metadata ?? [];
                $m['migracao_arvore'] = ['nova' => true] + ($m['migracao_arvore'] ?? []);
                $no->forceFill(['metadata' => $m])->save();
            }
        }
    }

    /** O que aponta para as subcategorias por id exato e muda de comportamento no --finalizar (informativo). */
    private function dependenciasDasSubcategorias($subs): void
    {
        $ids = $subs->pluck('id');
        $seg = DB::table('categoria_segmento')->whereIn('categoria_id', $ids)->count();
        $brindes = DB::table('brindes')->whereIn('condicao_categoria_id', $ids)->pluck('id');
        $recs = DB::table('recomendacoes')->whereIn('gatilho_categoria_id', $ids)->pluck('id');
        $this->plano[] = "dependências das subcategorias (o --finalizar muda o categoria_id dos produtos: revise antes): {$seg} vínculo(s) categoria_segmento; brindes por categoria (BrindeResolver): ".($brindes->implode(', ') ?: 'nenhum').'; recomendações por categoria (RecomendacaoRanker): '.($recs->implode(', ') ?: 'nenhuma');
    }

    // ------------------------------------------------------------------ finalizar (move e desativa; só com ok do PO)

    private function finalizar(): void
    {
        $conhecidas = $this->subcategoriasDoDePara();
        foreach ($conhecidas as $sub) {
            $meta = $sub->metadata ?? [];
            $ativaAntes = $meta['migracao_arvore']['ativa_antes'] ?? ($sub->status_id == 1);
            $pai = Categoria::find($sub->parent_id);

            if ($ativaAntes && (! $pai || $pai->status_id != 1)) {
                $this->plano[] = "MANTIDA: \"{$sub->title}\" está ativa sob um pai inativo; mover esconderia os produtos";

                continue;
            }
            if ($ativaAntes) {
                $mover = Produto::query()->where('categoria_id', $sub->id)->pluck('id');
                foreach ($mover->chunk(500) as $lote) {
                    DB::table('categoria_produto')->insertOrIgnore($lote->map(fn ($id) => [
                        'categoria_id' => $sub->id, 'produto_id' => $id, 'origem' => 'legado', 'created_at' => now(), 'updated_at' => now(),
                    ])->all());
                    // Sem tocar em updated_at: o rollback restaura o estado byte a byte.
                    DB::table('produtos')->whereIn('id', $lote)->update(['categoria_id' => $pai->id]);
                }
                $this->plano[] = "\"{$sub->title}\": {$mover->count()} produtos -> {$pai->title}; subcategoria desativada (não apagada)";
            } else {
                $this->plano[] = "\"{$sub->title}\": já estava inativa; {$this->idsDaSubcategoria($sub)->count()} produtos continuam escondidos";
            }
            $meta['migracao_arvore'] = ($meta['migracao_arvore'] ?? []) + ['ativa_antes' => (bool) $ativaAntes, 'pai_id' => $sub->parent_id];
            $sub->forceFill(['status_id' => 2, 'metadata' => $meta])->save();
        }
        $this->arvore->marcarEstado(CategoriaArvoreService::ESTADO_FINALIZADA);
        $this->dependenciasDasSubcategorias($conhecidas);
    }

    private function desfazerFinalizar(): void
    {
        $this->listarSegmentosHerdadosDepois();

        foreach (Categoria::query()->whereNotNull('metadata')->get() as $sub) {
            $m = $sub->metadata['migracao_arvore'] ?? null;
            if (! $m || ! array_key_exists('ativa_antes', $m)) {
                continue;
            }
            if ($m['ativa_antes']) {
                // Só quem ainda está no pai: o que o admin moveu depois do finalizar fica onde está.
                $devolver = DB::table('categoria_produto')->where('categoria_id', $sub->id)->where('origem', 'legado')->pluck('produto_id');
                $volta = Produto::query()->whereIn('id', $devolver)->where('categoria_id', $sub->parent_id)->pluck('id');
                DB::table('produtos')->whereIn('id', $volta)->update(['categoria_id' => $sub->id]);
                DB::table('categoria_produto')->where('categoria_id', $sub->id)->where('origem', 'legado')->delete();
                $this->plano[] = "\"{$sub->title}\": reativada, {$volta->count()} produtos de volta (".($devolver->count() - $volta->count()).' ficaram onde estão)';
                $sub->status_id = 1;
            }
            $meta = $sub->metadata;
            unset($meta['migracao_arvore']);
            $sub->forceFill(['metadata' => $meta ?: null])->save();
        }
        $this->arvore->limparEstado(CategoriaArvoreService::ESTADO_FINALIZADA);
    }

    // ------------------------------------------------------------------ rollback da migração (CBR 250 e ano)

    private function reverter(): void
    {
        foreach (Categoria::withoutGlobalScope('grupo')->whereNotNull('legado_ref')->get() as $no) {
            $m = $no->metadata['migracao_arvore'] ?? null;
            if (! $m || ! ($m['nova'] ?? false)) {
                continue;
            }
            $opcaoId = (int) substr($no->legado_ref, 13);
            if (isset($m['troca'])) {
                DB::table('produto_filtro_opcoes')->insertOrIgnore(array_map(fn ($pid) => ['produto_id' => $pid, 'filtro_opcao_id' => $m['troca']['de_opcao_id']], $m['troca']['produtos']));
            }
            DB::table('produto_filtro_opcoes')->where('filtro_opcao_id', $opcaoId)->delete();
            FiltroOpcao::whereKey($opcaoId)->update(['is_active' => false]);
            $this->plano[] = "opção \"{$no->title}\" desativada e desvinculada (não apagada)";
        }
        $this->arvore->esquecer();
        $this->arvore->sincronizarEspelho();
        $this->arvore->limparEstado(CategoriaArvoreService::ESTADO_MIGRADA);
    }

    /**
     * O rollback não desfaz segmento herdado de nó (o gate é por produto): lista quem ganhou segmento por herança
     * depois da migração, para o PO decidir se revisa à mão.
     */
    private function listarSegmentosHerdadosDepois(): void
    {
        $desde = DB::table('categoria_produto')->where('origem', 'legado')->min('created_at');
        if (! $desde) {
            return;
        }
        $linhas = DB::table('produto_segmento as ps')->join('produtos as p', 'p.id', '=', 'ps.produto_id')->join('segmentos as s', 's.id', '=', 'ps.segmento_id')
            ->where('ps.origem', 'categoria')->where('ps.created_at', '>=', $desde)->orderBy('p.id')->get(['p.id', 'p.title', 's.nome']);
        $this->plano[] = $linhas->count().' vínculo(s) de segmento herdado de nó depois da migração (o rollback NÃO os desfaz; revise se necessário):';
        foreach ($linhas as $l) {
            $this->plano[] = "  produto #{$l->id} \"{$l->title}\" -> segmento \"{$l->nome}\"";
        }
    }

    // ------------------------------------------------------------------ contagens e verificação

    /** @return array<string, mixed> */
    private function contagens(): array
    {
        $cats = Categoria::query()->get()->keyBy('id');
        $topo = fn ($id) => ($c = $cats->get($id)) ? ($c->parent_id ? ($cats->get($c->parent_id)?->title ?? $c->title) : $c->title) : '(sem categoria)';
        $produtos = Produto::query()->get(['id', 'categoria_id', 'status_id']);
        $vivos = Produto::query()->vivo()->pluck('produtos.id');
        $porTipo = $produtos->whereIn('id', $vivos)->groupBy(fn ($p) => $topo($p->categoria_id))->map->count()->sortKeys()->all();

        $opcoes = DB::table('produto_filtro_opcoes as l')->join('filtro_opcoes as o', 'o.id', '=', 'l.filtro_opcao_id')
            ->join('filtros as f', 'f.id', '=', 'o.filtro_id')->whereIn('l.produto_id', $vivos)
            ->whereIn('f.slug', ['marca_moto', 'modelo_moto'])
            ->selectRaw('f.slug as filtro, o.label as label, count(distinct l.produto_id) as n')->groupBy('f.slug', 'o.label')->get();

        return [
            'produtos_total' => $produtos->count(),
            'produtos_em_subcategorias' => $produtos->filter(fn ($p) => $cats->get($p->categoria_id)?->parent_id)->count(),
            'produtos_no_1_nivel' => $produtos->filter(fn ($p) => $cats->has($p->categoria_id) && ! $cats[$p->categoria_id]->parent_id)->count(),
            'produtos_vivos' => $vivos->count(),
            'produtos_escondidos' => $produtos->count() - $vivos->count(),
            'subcategorias_ativas' => $cats->filter(fn ($c) => $c->parent_id && $c->status_id == 1)->count(),
            'vinculos_segmento' => DB::table('produto_segmento')->count(),
            'nos_por_grupo' => Categoria::withoutGlobalScope('grupo')->selectRaw('grupo, count(*) as n')->groupBy('grupo')->pluck('n', 'grupo')->sortKeys()->all(),
            'segmentos_hash' => md5(DB::table('produto_segmento')->orderBy('produto_id')->orderBy('segmento_id')->get(['produto_id', 'segmento_id'])->toJson()),
            'categorias' => $produtos->pluck('categoria_id', 'id')->sortKeys()->all(),
            'opcoes_filtros' => $this->opcoesDeFiltros(),
            'vivos_ids' => $vivos->sort()->values()->all(),
            'por_tipo' => $porTipo,
            'por_marca' => $opcoes->where('filtro', 'marca_moto')->pluck('n', 'label')->sortKeys()->all(),
            'por_modelo' => $opcoes->where('filtro', 'modelo_moto')->pluck('n', 'label')->sortKeys()->all(),
        ];
    }

    /** @return string[] as opções que o visitante vê em GET /api/filtros ("filtro:slug"), filhos incluídos */
    private function opcoesDeFiltros(): array
    {
        $achatar = fn (array $opcoes, string $f, callable $self) => collect($opcoes)->flatMap(
            fn ($o) => array_merge(["$f:{$o['slug']}"], $self($o['children'] ?? [], $f, $self))
        )->all();
        $out = [];
        foreach (app(FiltroService::class)->listar() as $filtro) {
            $out = array_merge($out, $achatar($filtro['options'], $filtro['slug'], $achatar));
        }

        return collect($out)->unique()->sort()->values()->all();
    }

    private function imprimir(string $titulo, array $c): void
    {
        $this->line('');
        $this->info("$titulo:");
        $this->table(['Métrica', 'Valor'], collect($c)->except(['categorias', 'opcoes_filtros', 'vivos_ids', 'por_tipo', 'por_marca', 'por_modelo', 'nos_por_grupo', 'segmentos_hash'])->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->line('nós por grupo: '.json_encode($c['nos_por_grupo']));
        foreach (['por_tipo' => 'produtos vivos por tipo', 'por_marca' => 'por marca', 'por_modelo' => 'por modelo'] as $k => $rotulo) {
            $this->line("$rotulo: ".collect($c[$k])->map(fn ($n, $l) => "$l=$n")->implode(', '));
        }
    }

    /**
     * Para cada opção do contrato legado (tipo_produto e filtros), os ids dos produtos que `/api/produtos?filtros[x][]=y`
     * devolve ao visitante e a um cliente de cada segmento ativo (o gate de exclusividade entra na comparação).
     * Usa o mesmo FiltroQueryBuilder do endpoint.
     *
     * @return array<string, int[]> chave "quem|filtro:slug"
     */
    private function snapshot(): array
    {
        $builder = app(FiltroQueryBuilder::class);
        $out = [];
        $pares = Categoria::query()->whereNull('parent_id')->pluck('slug')->unique()->map(fn ($s) => ['tipo_produto', $s]);
        $opcoes = FiltroOpcao::query()->ativa()->with('Filtro')->get()->map(fn ($o) => [$o->Filtro->slug, $o->slug]);
        $quem = ['visitante' => null];
        foreach (Segmento::query()->where('ativo', true)->orderBy('id')->get() as $seg) {
            if ($cliente = $seg->clientes()->orderBy('usuarios.id')->first()) {
                $quem['segmento'.$seg->id] = $cliente;
            }
        }
        foreach ($quem as $rotulo => $cliente) {
            foreach ($pares->concat($opcoes) as [$filtro, $slug]) {
                try {
                    $q = Produto::query()->vivo()->visivelPara($cliente);
                    $builder->aplicar($q, [$filtro => [$slug]]);
                    $out["$rotulo|$filtro:$slug"] = $q->pluck('produtos.id')->sort()->values()->all();
                } catch (\Illuminate\Validation\ValidationException) {
                    $out["$rotulo|$filtro:$slug"] = [];
                }
            }
        }

        return $out;
    }

    /**
     * @param  bool  $permitirAmpliarAno  na migração, só os filtros de ano (produtos da BIZ 18/24) e o modelo CBR 250 (produtos da G160/CBR 250) podem ganhar produtos
     * @param  bool  $estrito  qualquer ampliação fora disso é falha (perda é sempre falha)
     * @return string[] falhas; vazio = equivalente (o que o cliente via continua visível, só reorganizado)
     */
    private function verificar(array $antes, array $depois, array $snapAntes, array $snapDepois, bool $permitirAmpliarAno, bool $estrito): array
    {
        $falhas = [];
        if ($antes['vivos_ids'] !== $depois['vivos_ids']) {
            $falhas[] = 'o conjunto de produtos visíveis mudou (produto sumiu ou apareceu)';
        }
        if ($antes['por_tipo'] !== $depois['por_tipo']) {
            $falhas[] = 'produtos por tipo divergem: '.json_encode($antes['por_tipo']).' x '.json_encode($depois['por_tipo']);
        }
        if ($depois['produtos_total'] !== $antes['produtos_total']) {
            $falhas[] = 'o total de produtos mudou';
        }
        if ($antes['segmentos_hash'] !== $depois['segmentos_hash']) {
            $falhas[] = 'os vínculos de segmento (exclusividade) mudaram: esta operação não pode tocar neles';
        }
        // O rollback do --finalizar devolve produtos às subcategorias de propósito: categoria_id não é comparável ali.
        if (! ($this->option('rollback') && $this->option('finalizar'))) {
            $falhas = array_merge($falhas, $this->verificarCategorias($antes['categorias'], $depois['categorias'], (bool) $this->option('finalizar')));
        }
        if ($permitirAmpliarAno) {
            // O snapshot só olha opções ativas: o que a migração deixou desativada passava batido (migrar, rollback, migrar).
            foreach (['modelo_moto:cbr-250', 'ano:2018-2024'] as $nova) {
                if (! in_array($nova, $depois['opcoes_filtros'], true)) {
                    $falhas[] = "$nova não aparece em /api/filtros depois da migração";
                }
            }
            if ($perdidas = array_diff($antes['opcoes_filtros'], $depois['opcoes_filtros'], ['ano:2018-2022'])) {
                $falhas[] = '/api/filtros perdeu opções: '.implode(', ', $perdidas);
            }
        }
        $comparadas = 0;
        foreach ($snapAntes as $chave => $ids) {
            $comparadas++;
            $dep = $snapDepois[$chave] ?? [];
            if ($perdidos = array_diff($ids, $dep)) {
                $falhas[] = "filtro $chave perdeu produtos: ".implode(',', array_slice($perdidos, 0, 10));
            }
            $novos = array_diff($dep, $ids);
            $esperado = $permitirAmpliarAno && (
                (str_contains($chave, '|ano:') && ! array_diff($novos, $this->idsBiz))
                || (str_ends_with($chave, '|modelo_moto:cbr-250') && ! array_diff($novos, $this->idsCbr))
            );
            if ($novos && $estrito && ! $esperado) {
                $falhas[] = "filtro $chave GANHOU produtos que não deveria: ".implode(',', array_slice($novos, 0, 10));
            }
        }
        $this->line('');
        $this->info("Equivalência do contrato legado: $comparadas consultas (visitante e um cliente de cada segmento ativo); ".($falhas ? 'COM FALHAS (abaixo).' : 'nenhuma perdeu nem ganhou produto fora do esperado.'));

        return $falhas;
    }

    /** Passo 1 e rollback do passo 1: nenhum produto muda de categoria. --finalizar: só do filho para o pai_id registrado. */
    private function verificarCategorias(array $antes, array $depois, bool $finalizar): array
    {
        $falhas = [];
        $pai = $finalizar ? Categoria::query()->whereNotNull('metadata')->get()->mapWithKeys(fn ($c) => [$c->id => $c->metadata['migracao_arvore']['pai_id'] ?? null])->all() : [];
        foreach ($antes as $id => $cat) {
            $dep = $depois[$id] ?? null;
            if ($dep !== $cat && (! $finalizar || ($pai[$cat] ?? null) !== $dep)) {
                $falhas[] = "produto #$id mudou de categoria ($cat -> ".($dep ?? 'nenhuma').') fora do esperado';
            }
        }

        return $falhas;
    }

    private function norm(string $titulo): string
    {
        $titulo = Str::upper(preg_replace('/\s+/u', ' ', trim($titulo)));

        return self::APELIDOS[$titulo] ?? $titulo;
    }
}
