<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Foto;
use App\Models\Produto;
use App\Models\Segmento;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Serviço único da árvore de classificação (ADR 0022, fase 3a). A árvore inteira (~150 nós, todos os grupos)
 * é carregada numa query e descendentes/ancestrais saem em PHP (MySQL 5.7: sem CTE recursiva).
 *
 * Os filtros legados (`filtros`/`filtro_opcoes`/`produto_filtro_opcoes`) seguem como FONTE do contrato do app
 * vc <= 14; os nós e `categoria_produto` são o espelho em que a navegação nova e o segmento herdado leem.
 */
class CategoriaArvoreService
{
    public const GRUPO_POR_FILTRO = [
        'marca_moto' => 'moto', 'modelo_moto' => 'moto', 'cilindrada' => 'cilindrada', 'ano' => 'ano',
        'cor' => 'cor', 'acabamento' => 'acabamento', 'tema' => 'tema',
    ];

    /** Marcas de estado da migração (tabela `catalogo_estado`). */
    public const ESTADO_MIGRADA = 'arvore_migrada';

    public const ESTADO_FINALIZADA = 'arvore_finalizada';

    private ?Collection $nos = null;

    public function estado(string $chave): bool
    {
        return Schema::hasTable('catalogo_estado') && DB::table('catalogo_estado')->where('chave', $chave)->exists();
    }

    public function marcarEstado(string $chave): void
    {
        DB::table('catalogo_estado')->insertOrIgnore(['chave' => $chave, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function limparEstado(string $chave): void
    {
        DB::table('catalogo_estado')->where('chave', $chave)->delete();
    }

    /** @return Collection<int, Categoria> id => nó (todos os grupos, inclusive inativos; sem apagados) */
    public function nos(): Collection
    {
        return $this->nos ??= Categoria::withoutGlobalScope('grupo')->orderBy('ordem')->orderBy('title')->get()->keyBy('id');
    }

    public function esquecer(): void
    {
        $this->nos = null;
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

    // ------------------------------------------------------------------ espelho dos filtros legados

    /**
     * Reconcilia nós e `categoria_produto` (origem manual) com `filtro_opcoes`/`produto_filtro_opcoes`. Idempotente;
     * só toca nós com `legado_ref` e vínculos manuais deles (nunca os `legado`, nem os nós criados no CMS).
     *
     * @return array{nos_criados:int, vinculos_criados:int, vinculos_removidos:int}
     */
    public function sincronizarEspelho(): array
    {
        $r = ['nos_criados' => 0, 'vinculos_criados' => 0, 'vinculos_removidos' => 0];
        $filtros = Filtro::query()->pluck('slug', 'id');
        $opcoes = FiltroOpcao::query()->orderBy('filtro_id')->orderBy('sort_order')->orderBy('label')->get();
        $noPorOpcao = [];
        $existentes = Categoria::withoutGlobalScope('grupo')->withTrashed()->where('legado_ref', 'like', 'filtro_opcao:%')->get()->keyBy('legado_ref');

        // Pais (marca) antes dos filhos (modelo).
        foreach ($opcoes->sortBy(fn ($o) => $o->parent_id ? 1 : 0) as $o) {
            $grupo = self::GRUPO_POR_FILTRO[$filtros[$o->filtro_id] ?? ''] ?? null;
            if (! $grupo) {
                continue;
            }
            $ref = 'filtro_opcao:'.$o->id;
            $dados = [
                'title' => $o->label, 'slug' => $o->slug, 'grupo' => $grupo, 'ordem' => $o->sort_order,
                'status_id' => $o->is_active ? 1 : 2,
                'parent_id' => $o->parent_id ? ($noPorOpcao[$o->parent_id] ?? null) : null,
                'metadata' => array_filter(array_merge($o->metadata ?? [], [
                    'valor' => $o->valor, 'ano_inicio' => $o->ano_inicio, 'ano_fim' => $o->ano_fim,
                ]), fn ($v) => $v !== null),
            ];
            $no = $existentes->get($ref);
            if (! $no) {
                $no = new Categoria;
                $no->legado_ref = $ref;
                $r['nos_criados']++;
            }
            if ($no->trashed()) { // apagado no CMS: não ressuscita
                $noPorOpcao[$o->id] = $no->id;

                continue;
            }
            // Marca da migração (rollback) vive no nó e sobrevive à ressincronização.
            if (isset($no->metadata['migracao_arvore'])) {
                $dados['metadata']['migracao_arvore'] = $no->metadata['migracao_arvore'];
            }
            $no->forceFill($dados)->save();
            $noPorOpcao[$o->id] = $no->id;
        }
        $this->esquecer();

        $desejados = [];
        DB::table('produto_filtro_opcoes')->orderBy('produto_id')->orderBy('filtro_opcao_id')->get()->each(function ($l) use (&$desejados, $noPorOpcao) {
            if (isset($noPorOpcao[$l->filtro_opcao_id])) {
                $desejados[$noPorOpcao[$l->filtro_opcao_id].':'.$l->produto_id] = [$noPorOpcao[$l->filtro_opcao_id], $l->produto_id];
            }
        });
        $atuais = [];
        DB::table('categoria_produto')->where('origem', 'manual')->whereIn('categoria_id', array_values($noPorOpcao))
            ->get()->each(function ($l) use (&$atuais) {
                $atuais[$l->categoria_id.':'.$l->produto_id] = [$l->categoria_id, $l->produto_id];
            });

        $novos = array_diff_key($desejados, $atuais);
        $sobras = array_diff_key($atuais, $desejados);
        // Quem ganha/perde nó com segmento precisa herdar/perder junto (B6): guarda os nós de antes dos produtos tocados.
        $tocados = collect($novos)->merge($sobras)->pluck(1)->unique()->values()->all();
        $comSegmento = $tocados && DB::table('categoria_segmento')->exists();
        $nosAntes = $comSegmento ? $this->nosDosProdutos($tocados) : [];
        foreach (array_chunk(array_values($novos), 500) as $lote) {
            DB::table('categoria_produto')->insertOrIgnore(array_map(fn ($p) => [
                'categoria_id' => $p[0], 'produto_id' => $p[1], 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now(),
            ], $lote));
        }
        $r['vinculos_criados'] = count($novos);

        foreach (collect($sobras)->groupBy(0) as $noId => $pares) {
            DB::table('categoria_produto')->where('origem', 'manual')->where('categoria_id', $noId)
                ->whereIn('produto_id', $pares->pluck(1)->all())->delete();
        }
        $r['vinculos_removidos'] = count($sobras);

        if ($comSegmento) {
            foreach (Produto::query()->whereIn('id', $tocados)->get() as $produto) {
                $this->sincronizarSegmentos($produto, $nosAntes[$produto->id] ?? []);
            }
        }

        return $r;
    }

    // ------------------------------------------------------------------ nós de filtro (marca, modelo, cilindrada, ano, cor...)

    /** Filtro legado que alimenta o contrato do app vc <= 14 para o par grupo/papel. */
    public static function filtroDoGrupo(string $grupo, ?string $papel): string
    {
        return $grupo === 'moto' ? ($papel === 'modelo' ? 'modelo_moto' : 'marca_moto') : $grupo;
    }

    /** Nó de filtro editável pelo CMS: qualquer grupo != tipo com opção legada correspondente. */
    public function noDeFiltro(int $id): ?Categoria
    {
        return Categoria::withoutGlobalScope('grupo')->where('grupo', '!=', Categoria::GRUPO_TIPO)
            ->where('legado_ref', 'like', 'filtro_opcao:%')->find($id);
    }

    /**
     * Cria a opção em `filtro_opcoes` (fonte do contrato legado) e o nó espelhado, juntos.
     *
     * @param  array<string, mixed>  $d  grupo, papel, title, slug, parent_id, status_id, ordem, hex, ano_inicio, ano_fim
     */
    public function criarNoDeFiltro(array $d): Categoria
    {
        return DB::transaction(function () use ($d) {
            $filtro = Filtro::query()->where('slug', self::filtroDoGrupo($d['grupo'], $d['papel'] ?? null))->firstOrFail();
            $pai = ! empty($d['parent_id']) ? Categoria::withoutGlobalScope('grupo')->find($d['parent_id']) : null;
            $opcao = FiltroOpcao::query()->create([
                'filtro_id' => $filtro->id,
                'parent_id' => $pai ? (int) substr((string) $pai->legado_ref, 13) : null,
                'slug' => $d['slug'], 'label' => $d['title'], 'valor' => $d['slug'],
                'ano_inicio' => $d['ano_inicio'] ?? null, 'ano_fim' => $d['ano_fim'] ?? null,
                'sort_order' => $d['ordem'] ?? ((int) FiltroOpcao::where('filtro_id', $filtro->id)->max('sort_order') + 1),
                'is_active' => (int) $d['status_id'] === 1,
                'metadata' => ! empty($d['hex']) ? ['hex' => $d['hex']] : null,
            ]);

            return $this->noDaOpcao($opcao);
        });
    }

    /** Atualiza título, status, ordem, hex e anos (slug, grupo e pai são imutáveis: o app antigo referencia o slug). */
    public function atualizarNoDeFiltro(Categoria $no, array $d): Categoria
    {
        return DB::transaction(function () use ($no, $d) {
            $opcao = FiltroOpcao::query()->findOrFail((int) substr($no->legado_ref, 13));
            $opcao->fill(array_filter([
                'label' => $d['title'] ?? null,
                'sort_order' => $d['ordem'] ?? null,
                'is_active' => isset($d['status_id']) ? (int) $d['status_id'] === 1 : null,
            ], fn ($v) => $v !== null));
            if ($no->grupo === 'ano') { // os dois extremos são reescritos: dá para tirar um deles
                $opcao->ano_inicio = $d['ano_inicio'] ?? null;
                $opcao->ano_fim = $d['ano_fim'] ?? null;
            }
            if (! empty($d['hex'])) {
                $opcao->metadata = array_merge($opcao->metadata ?? [], ['hex' => $d['hex']]);
            }
            $opcao->save();

            return $this->noDaOpcao($opcao);
        });
    }

    /** Apaga o nó (soft) e desativa a opção legada (o slug fica reservado: nada do app antigo some por reaproveitamento). */
    public function excluirNoDeFiltro(Categoria $no): void
    {
        DB::transaction(function () use ($no) {
            FiltroOpcao::query()->whereKey((int) substr($no->legado_ref, 13))->update(['is_active' => false]);
            $no->delete();
            $this->esquecer();
        });
    }

    private function noDaOpcao(FiltroOpcao $opcao): Categoria
    {
        $this->sincronizarEspelho();
        $this->esquecer();

        return Categoria::withoutGlobalScope('grupo')->where('legado_ref', 'filtro_opcao:'.$opcao->id)->firstOrFail();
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
     * Define os nós do produto (além do tipo principal). Grava `categoria_produto` e também os filtros legados
     * dos nós com `legado_ref` (e seus pais), para o contrato do app antigo seguir correto.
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
            // Dual-write: só os nós espelhados de filtro (legado_ref) existem como opção legada.
            $opcaoIds = collect($grava)->map(fn ($id) => (string) $nos[$id]->legado_ref)
                ->filter(fn ($ref) => str_starts_with($ref, 'filtro_opcao:'))->map(fn ($ref) => (int) substr($ref, 13))->all();
            $dosNos = FiltroOpcao::query()->whereIn('id', $opcaoIds)->pluck('id')->all();
            // Opções legadas de nós sem espelho (criadas só em filtro_opcoes e ainda não sincronizadas) não se perdem.
            $espelhadas = DB::table('categorias')->whereNull('deleted_at')->where('legado_ref', 'like', 'filtro_opcao:%')->pluck('legado_ref')
                ->map(fn ($ref) => (int) substr($ref, 13))->all();
            $preservar = DB::table('produto_filtro_opcoes')->where('produto_id', $produto->id)
                ->whereNotIn('filtro_opcao_id', $espelhadas)->pluck('filtro_opcao_id')->all();
            $produto->FiltroOpcoes()->sync(array_values(array_unique(array_merge($dosNos, $preservar))));
        });

        return $grava;
    }

    /**
     * Produtos distintos ligados ao nó (R7): tipo principal, `categoria_produto` (menos o vínculo `legado`) e, nos nós
     * espelhados de filtro, a opção legada. Produto apagado não conta.
     */
    public function contarProdutos(Categoria $no): int
    {
        $ids = Produto::query()->where('categoria_id', $no->id)->pluck('id')
            ->merge(DB::table('categoria_produto')->where('categoria_id', $no->id)->where('origem', '!=', 'legado')->pluck('produto_id'));
        if (str_starts_with((string) $no->legado_ref, 'filtro_opcao:')) {
            $ids = $ids->merge(DB::table('produto_filtro_opcoes')->where('filtro_opcao_id', (int) substr($no->legado_ref, 13))->pluck('produto_id'));
        }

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

    /** Carrossel do site: migrada, o tipo de 1º nível (marca/modelo vêm da árvore); antes, só as folhas. Com o gate 0015. */
    public function vitrineDoSite(?Usuario $cliente): Collection
    {
        return Categoria::with(['Produto' => fn ($q) => $q->has('Fotos'), 'Produto.Fotos'])
            ->ativo()
            ->when($this->estado(self::ESTADO_MIGRADA), fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->vitrine())
            ->visivelPara($cliente)
            ->get();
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
        $ordenar = fn (array $itens) => collect($itens)->sortBy([['ordem', 'asc'], ['title', 'asc']])->values()->map(fn ($i) => array_diff_key($i, ['ordem' => 1]))->all();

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
