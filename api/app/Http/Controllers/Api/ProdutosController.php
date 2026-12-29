<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ProdutoRequest;
use App\Models\Categoria;
use App\Models\Foto;
use App\Models\Produto;
use App\Models\QuantidadeProduto;
use App\Services\CategoriaArvoreService;
use App\Support\PrecoEmMassa;
use App\Support\Variacoes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProdutosController extends ApiController
{
    public $name = 'produtos';

    public $label = 'Produtos';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Produto();
        $this->relations = ['Categoria', 'Status', 'Quantidades', 'Quantidade', 'Fotos'];
        $this->searchableColumns = ['title', 'codigo'];
        $this->additionalOrders = [
            [
                'column' => 'title',
                'dir' => 'asc',
            ],
        ];
    }

    /**
     * `Segmentos` só entra aqui — detalhe de cadastro (GET produtos/cadastros/{id},
     * qualquer usuário autenticado do CMS) — para o multi-select do form pré-marcar
     * os vínculos existentes. NÃO entra na serialização do catálogo público
     * (VitrinesController), que só expõe o booleano `exclusivo` (ADR 0015).
     */
    protected function beforeShow(Model $model)
    {
        $model->Fotos;
        $model->Quantidades;
        $model->Quantidade;
        // Herdado do nó exclusivo: o form mostra marcado e desabilitado, "via categoria X" (#115).
        $model->Segmentos->each(fn ($segmento) => $segmento->setAttribute('origem', $segmento->pivot->origem)
            ->setAttribute('via_categoria', $segmento->pivot->origem === 'categoria' ? $this->arvore()->noQueVincula($segmento, $model->id)?->title : null));

        return $model->makeVisible(['codigo', 'oculto_ios']);
    }

    public function store(ProdutoRequest $request)
    {
        $dados = $request->validated();

        $produto = Produto::create([
            'status_id' => $dados['status_id'],
            'categoria_id' => $dados['categoria_id'],
            'title' => $dados['title'],
            'description' => $dados['description'],
            'oculto_ios' => $dados['oculto_ios'] ?? false,
            ...$this->variacoesEVariantes($dados, null),
        ]);

        foreach ($dados['fotos'] as $foto) {
            $foto = Foto::find($foto['id']);
            $produto->fotos()->save($foto);
        }
        foreach ($dados['quantidades'] as $quantidade) {
            $produto->quantidades()->create([
                'quantidade_tipo_id' => $quantidade['quantidade_tipo_id'],
                'quantidade' => $quantidade['quantidade'],
                'prev_price' => isset($quantidade['prev_price']) ? $this->priceToFloat($quantidade['prev_price']) : null,
                'price' => $this->priceToFloat($quantidade['price']),
            ]);
        }

        $this->arvore()->sincronizarSegmentos($produto);

        return response()->json(['message' => 'Produto cadastrado com sucesso', 'id' => $produto->id]);
    }

    public function update($id, ProdutoRequest $request)
    {
        $dados = $request->validated();

        $produto = Produto::find($id);

        abort_if(! $produto, 404);

        $antes = $this->arvore()->nosDosProdutos([$produto->id])[$produto->id];

        DB::transaction(function () use ($produto, $dados, $antes) {
            $produto->update([
                'status_id' => $dados['status_id'],
                'categoria_id' => $dados['categoria_id'],
                'title' => $dados['title'],
                'description' => $dados['description'],
                'oculto_ios' => $dados['oculto_ios'] ?? $produto->oculto_ios,
                ...$this->variacoesEVariantes($dados, $produto),
            ]);

            foreach ($dados['fotos'] as $foto) {
                $foto = Foto::find($foto['id']);
                $produto->fotos()->save($foto);
            }

            foreach ($dados['quantidades'] as $quantidade) {
                foreach ($produto->quantidades as $q) {
                    $q->delete();
                }

                $produto->quantidades()->create([
                    'quantidade_tipo_id' => $quantidade['quantidade_tipo_id'],
                    'quantidade' => $quantidade['quantidade'],
                    'prev_price' => isset($quantidade['prev_price']) ? $this->priceToFloat($quantidade['prev_price']) : null,
                    'price' => $this->priceToFloat($quantidade['price']),
                ]);
            }

            $this->arvore()->sincronizarSegmentos($produto, $antes);
        });

        return response()->json(['message' => 'Produto atualizado com sucesso']);
    }

    /**
     * Código, variantes e a cópia legada das variações. Com variantes (ADR 0022), `variacoes` é derivado
     * delas (grupo único "Opção", o que o app vc ≤ 14 entende); sem elas vale o que o CMS mandou (ADR 0019).
     */
    private function variacoesEVariantes(array $dados, ?Produto $anterior): array
    {
        $variantes = Variacoes::limparVariantes($dados['variantes'] ?? null);
        $grupos = Variacoes::limparGrupos($dados['variacoes'] ?? null);
        if ($variantes) {
            $grupos = Variacoes::gruposLegados($variantes);
        } elseif ($anterior && $this->semOrdem($grupos) === $this->semOrdem(Variacoes::gruposLegados(Variacoes::limparVariantes($anterior->variantes)))) {
            // Remover as variantes remove a grade: o form antigo reenvia a cópia derivada ("Opção") do estado anterior.
            $grupos = [];
        }

        return [
            'codigo' => filled($dados['codigo'] ?? null) ? trim($dados['codigo']) : null,
            'variantes' => $variantes ?: null,
            'variacoes' => $grupos ?: null,
        ];
    }

    /** Grade comparável sem depender da ordem dos grupos nem dos valores (o form pode reordenar). */
    private function semOrdem(array $grupos): array
    {
        $norm = array_map(fn ($g) => ['nome' => $g['nome'] ?? '', 'valores' => collect($g['valores'] ?? [])->sort()->values()->all()], $grupos);
        usort($norm, fn ($a, $b) => strcmp($a['nome'], $b['nome']));

        return $norm;
    }

    public function ativacoes(Request $request)
    {
        return $this->mudarStatusEmMassa($request, 1);
    }

    public function desativacoes(Request $request)
    {
        return $this->mudarStatusEmMassa($request, 2);
    }

    /**
     * Ativar/desativar em massa (#97): `ids[]` da seleção, ou `todos=1` com os mesmos filtros
     * da listagem (`search`, `ativo`, `categoria_no`, `exclusivo`, `segmento`).
     */
    private function mudarStatusEmMassa(Request $request, int $status)
    {
        $query = $this->selecaoEmMassa($request);

        // Só os que mudam: a contagem do feedback é a real, igual em MySQL e SQLite.
        $total = $query->where('produtos.status_id', '!=', $status)->update(['status_id' => $status]);
        $verbo = $status === 1 ? 'ativado' : 'desativado';

        return response()->json([
            'message' => $total === 1 ? "1 produto $verbo" : "$total produtos {$verbo}s",
            'total' => $total,
        ]);
    }

    /**
     * Busca da tabela do CMS (e da seleção em massa, que a reusa): além de título e código, o **id**, que é o
     * "Cód." que o site mostra ao cliente. Aceita "278", "cód. 278", "Cód 278" e "#278".
     */
    protected function buscar($query, string $search): void
    {
        $id = preg_match('/^\s*(?:c[óo]d(?:igo)?\.?|#)?\s*(\d+)\s*$/iu', $search, $m) ? (int) $m[1] : null;

        $query->where(function ($busca) use ($search, $id) {
            parent::buscar($busca, $search);
            if ($id !== null) {
                $busca->orWhere('produtos.id', $id);
            }
        });
    }

    /** Produtos da seleção em massa (#97): `ids[]`, ou `todos=1` com os filtros da listagem. */
    private function selecaoEmMassa(Request $request)
    {
        $request->validate([
            'todos' => ['sometimes', 'boolean'],
            'ids' => ['required_unless:todos,1,true', 'array', 'max:1000'],
            'ids.*' => ['integer', 'distinct', Rule::exists('produtos', 'id')->whereNull('deleted_at')],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $query = Produto::query();
        if ($request->boolean('todos')) {
            if ($request->filled('search')) {
                $this->buscar($query, $request->input('search'));
            }
            $this->filtroExtra($query, $request);
        } else {
            $query->whereIn('produtos.id', $request->input('ids'));
        }

        return $query;
    }

    /**
     * Prévia do preço em massa (#166): os grupos de embalagem da seleção e, com `embalagem` e `preco`
     * (e `prev_price`, se promocional), quantos produtos mudam, quem fica de fora (e por quê) e a lista
     * do que muda, paginada (`pagina`, 5 por página).
     */
    public function previasPrecos(Request $request)
    {
        $selecao = $this->selecaoEmMassa($request);
        $completa = $request->filled(['embalagem', 'preco']);
        if ($completa) {
            $this->validarAlteracaoDePreco($request);
            $request->validate(['pagina' => ['sometimes', 'integer', 'min:1']]);
        }

        $selecionados = (clone $selecao)->count();
        $linhas = $this->embalagensDaSelecao($selecao)->get();
        $resposta = ['selecionados' => $selecionados, 'grupos' => PrecoEmMassa::grupos($linhas)];
        if (! $completa) {
            return response()->json($resposta);
        }

        $plano = $this->planoDePreco($request, $selecionados, $linhas);
        $titulos = Produto::whereIn('id', array_unique(array_column($plano['mudancas'], 'produto_id')))->pluck('title', 'id');
        $itens = collect($plano['mudancas'])
            ->map(fn ($m) => [
                'novo' => $m['quantidade_produto_id'] === null,
                'outras' => $m['outras'] ?? [],
                'produto_id' => $m['produto_id'],
                'title' => $titulos[$m['produto_id']] ?? '',
                'embalagem' => $m['embalagem'],
                'antes' => $m['price_antes'],
                'depois' => $m['price_depois'],
                'riscado_antes' => $m['prev_price_antes'],
                'riscado_depois' => $m['prev_price_depois'],
            ])
            // Primeiro quem muda, depois quem ganha (os que já têm outra embalagem na frente).
            // Sem acento e sem caixa: "Águia" antes de "Zebra", "Faixa de" antes de "Faixa Kit".
            ->sortBy([['novo', 'asc'], fn ($a, $b) => ($b['outras'] !== []) <=> ($a['outras'] !== []), fn ($a, $b) => strcmp(Str::ascii(mb_strtolower($a['title'])), Str::ascii(mb_strtolower($b['title']))), ['produto_id', 'asc']])
            ->values();
        $porPagina = 5;
        $ultima = max(1, (int) ceil($itens->count() / $porPagina));
        $pagina = min($request->integer('pagina', 1), $ultima);

        return response()->json($resposta + [
            'alterar' => $plano['alterar'],
            'criar' => $itens->where('novo', true)->count(),
            'criar_com_outra' => $itens->where('novo', true)->filter(fn ($i) => $i['outras'] !== [])->count(),
            'podem_criar' => $plano['podem_criar'],
            'fora' => $plano['fora'],
            'itens' => $itens->forPage($pagina, $porPagina)->values(),
            'paginacao' => ['pagina' => $pagina, 'ultima_pagina' => $ultima, 'por_pagina' => $porPagina, 'total' => $itens->count()],
        ]);
    }

    /**
     * Aplica o preço em massa (#166) numa transação e grava o lote no log (alteracoes_precos). `esperado`
     * é o N da prévia: se a seleção mudou desde então, 409 e o CMS refaz a prévia.
     */
    public function alteracoesPrecos(Request $request)
    {
        $selecao = $this->selecaoEmMassa($request);
        $this->validarAlteracaoDePreco($request);
        $request->validate([
            'esperado' => ['required', 'integer', 'min:1'],
            'esperado_criar' => ['sometimes', 'integer', 'min:0'],
        ]);

        return DB::transaction(function () use ($request, $selecao) {
            $selecionados = (clone $selecao)->count();
            $linhas = $this->embalagensDaSelecao($selecao)->lockForUpdate()->get();
            $plano = $this->planoDePreco($request, $selecionados, $linhas);

            $criadas = count(array_filter($plano['mudancas'], fn ($m) => $m['quantidade_produto_id'] === null));
            if ($plano['alterar'] !== $request->integer('esperado') || $criadas !== $request->integer('esperado_criar')) {
                return response()->json([
                    'message' => 'A seleção mudou desde a prévia. Confira de novo antes de alterar.',
                    'alterar' => $plano['alterar'],
                ], 409);
            }

            // O log guarda o antigo e o novo de cada embalagem nos itens; no lote, `riscado` = promocional.
            $lote = DB::table('alteracoes_precos')->insertGetId([
                'user_id' => $request->user()?->id,
                'modo' => 'definir',
                'valor' => (float) $request->input('preco'),
                'embalagem' => $request->input('embalagem'),
                'riscado' => $request->filled('prev_price'),
                'selecao' => json_encode($request->only(['ids', 'todos', 'search', 'categoria_no', 'categoria_nos', 'ativo', 'exclusivo', 'segmento', 'criar'])),
                'produtos' => $plano['alterar'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($plano['mudancas'] as &$m) {
                $valores = ['price' => $m['price_depois'], 'prev_price' => $m['prev_price_depois']];
                if ($m['quantidade_produto_id'] !== null) {
                    QuantidadeProduto::whereKey($m['quantidade_produto_id'])->update($valores);

                    continue;
                }
                $m['quantidade_produto_id'] = QuantidadeProduto::forceCreate($valores + [
                    'produto_id' => $m['produto_id'],
                    'produto_type' => (new Produto())->getMorphClass(),
                    'quantidade_tipo_id' => $m['quantidade_tipo_id'],
                    'quantidade' => $m['quantidade'],
                ])->id;
            }
            unset($m);
            foreach (array_chunk($plano['mudancas'], 500) as $bloco) {
                DB::table('alteracoes_precos_itens')->insert(array_map(
                    fn ($m) => ['alteracao_preco_id' => $lote] + collect($m)->except(['embalagem', 'quantidade_tipo_id', 'quantidade', 'outras'])->all(),
                    $bloco
                ));
            }

            $n = $plano['alterar'];

            $alterados = $n - $criadas;
            $partes = array_filter([
                $alterados ? ($alterados === 1 ? '1 produto com o preço alterado' : "$alterados produtos com o preço alterado") : null,
                $criadas ? ($criadas === 1 ? '1 produto com a embalagem criada' : "$criadas produtos com a embalagem criada") : null,
            ]);

            return response()->json([
                'message' => implode(' e ', $partes),
                'criados' => $criadas,
                'alterados' => $n,
                'lote' => $lote,
            ]);
        });
    }

    private function validarAlteracaoDePreco(Request $request): void
    {
        $request->validate([
            'criar' => ['sometimes', 'boolean'],
            'embalagem' => ['required', 'string', 'regex:/^\d+-(un|par)(-(cartela|pacote))?$/'],
            'preco' => ['required', 'numeric', 'gt:0', 'max:'.PrecoEmMassa::MAXIMO],
            // Promocional: o preço antigo aparece riscado, então tem de ser maior que o novo.
            'prev_price' => ['nullable', 'numeric', 'gt:preco', 'max:'.PrecoEmMassa::MAXIMO],
        ], [
            'embalagem.regex' => 'Escolha uma embalagem.',
            'prev_price.gt' => 'O preço antigo tem de ser maior que o novo.',
        ]);
    }

    private function embalagensDaSelecao($selecao)
    {
        return QuantidadeProduto::query()
            ->with('QuantidadeTipo')
            ->where('produto_type', (new Produto())->getMorphClass())
            ->whereIn('produto_id', (clone $selecao)->select('produtos.id'))
            ->orderBy('id');
    }

    private function planoDePreco(Request $request, int $selecionados, $linhas): array
    {
        return PrecoEmMassa::plano(
            $selecionados,
            $linhas,
            $request->input('embalagem'),
            round((float) $request->input('preco'), 2),
            $request->filled('prev_price') ? round((float) $request->input('prev_price'), 2) : null,
            $request->boolean('criar'),
        );
    }

    /**
     * Produtos que já usam um código (aviso do CMS; o código NÃO é único). `exceto` = o produto em edição.
     */
    public function codigos(Request $request, string $codigo)
    {
        $produtos = Produto::query()
            ->where('codigo', $codigo)
            ->when($request->filled('exceto'), fn ($q) => $q->where('id', '!=', $request->integer('exceto')))
            ->orderBy('id')
            ->get(['id', 'title']);

        return response()->json(['data' => $produtos]);
    }

    /**
     * Busca leve p/ o picker de produto do CMS (D2): tokeniza por espaço, casa título
     * OR código (id) exato quando `q` é numérico. Payload mínimo {id,title} — sem
     * fotos/quantidades, ao contrário de VitrinesController@produtos (catálogo público).
     */
    public function busca(Request $request)
    {
        $request->validate([
            'q' => ['required', 'string', 'min:3'],
            'pagina' => ['sometimes', 'integer', 'min:1'],
        ]);

        $termo = $request->string('q')->value();
        $tokens = array_values(array_filter(preg_split('/\s+/u', trim($termo))));
        $codigo = preg_replace('/\D+/', '', $termo);

        $produtos = Produto::query()
            ->ativo()
            ->where(function ($query) use ($tokens, $codigo, $termo) {
                $query->where(function ($titulo) use ($tokens) {
                    foreach ($tokens as $token) {
                        $titulo->where('title', 'like', '%'.$token.'%');
                    }
                });

                if ($codigo !== '') {
                    $query->orWhere('id', (int) $codigo);
                }

                $query->orWhere('codigo', 'like', addcslashes(trim($termo), '%_\\').'%');
            })
            ->orderBy('title')
            ->paginate(10, ['id', 'title'], 'pagina', $request->integer('pagina', 1));

        return response()->json([
            'data' => $produtos->items(),
            'pagination' => [
                'pagina' => $produtos->currentPage(),
                'ultima_pagina' => $produtos->lastPage(),
                'total' => $produtos->total(),
            ],
        ]);
    }

    /**
     * Sync do set de Segmentos do Produto (produto-side; casa 1:1 com o
     * multi-select do form de Produto do CMS). Lista vazia desata todos os
     * vínculos e torna o produto aberto. Admin-only (grupo de rotas).
     */
    public function segmentos($id, Request $request)
    {
        $produto = Produto::find($id);

        abort_if(! $produto, 404);

        $request->validate([
            'segmento_ids' => ['present', 'array'],
            'segmento_ids.*' => ['integer', 'exists:segmentos,id'],
        ]);

        // O form só mexe nos vínculos manuais (#115); o herdado do nó exclusivo fica, e não vira manual.
        $herdados = $produto->Segmentos()->wherePivot('origem', 'categoria')->pluck('segmentos.id')->all();
        $produto->Segmentos()->wherePivot('origem', 'manual')
            ->sync(array_diff(array_map('intval', $request->input('segmento_ids', [])), $herdados));
        $this->arvore()->sincronizarSegmentos($produto);

        return response()->json(['message' => 'Segmentos do produto atualizados']);
    }

    /**
     * `categoria_nos[]=<id>` (qualquer grupo): produto no nó ou em descendente, por tipo principal ou `categoria_produto`
     * (sem o vínculo `legado`). OU entre nós do mesmo grupo, E entre grupos (regra R4 da ADR 0022).
     */
    protected function filtroExtra($query, Request $request): void
    {
        $existe = Rule::exists('categorias', 'id')->whereNull('deleted_at');
        $request->validate([
            'categoria_nos' => ['sometimes', 'array'],
            'categoria_nos.*' => ['integer', $existe],
            'categoria_no' => ['sometimes', 'integer', $existe],
            'segmento' => ['sometimes', 'integer', 'exists:segmentos,id'],
            'exclusivo' => ['sometimes', 'in:true,false,1,0'],
            'ativo' => ['sometimes', 'in:true,false,1,0'],
        ]);
        // Filtros nomeados da lista do CMS; convivem entre si e com `filterBy`/`categoria_nos`.
        if ($request->filled('ativo')) {
            $query->where('produtos.status_id', $request->boolean('ativo') ? 1 : 2);
        }
        if ($request->filled('segmento')) {
            $query->whereIn('produtos.id', DB::table('produto_segmento')->where('segmento_id', $request->input('segmento'))->select('produto_id'));
        }
        if ($request->filled('exclusivo')) {
            $comSegmento = DB::table('produto_segmento')->select('produto_id');
            $request->boolean('exclusivo')
                ? $query->whereIn('produtos.id', $comSegmento)
                : $query->whereNotIn('produtos.id', $comSegmento);
        }
        // `categoria_no` = um nó só (mesma regra de `categoria_nos[]`).
        $ids = array_map('intval', array_merge(
            (array) $request->input('categoria_nos', []),
            $request->filled('categoria_no') ? [$request->input('categoria_no')] : []
        ));
        if (! $ids) {
            return;
        }
        $arvore = $this->arvore();
        $nos = $arvore->nos();
        $porGrupo = collect($ids)->filter(fn ($id) => $nos->has($id))->groupBy(fn ($id) => $nos[$id]->grupo);
        // Id desconhecido não filtra nada por engano: não casa com ninguém.
        if ($porGrupo->isEmpty()) {
            $query->whereRaw('1 = 0');
        }
        foreach ($porGrupo as $grupoIds) {
            $subarvore = $arvore->descendentes($grupoIds->all());
            $query->where(fn ($q) => $q->whereIn('produtos.categoria_id', $subarvore)
                ->orWhereIn('produtos.id', DB::table('categoria_produto')->whereIn('categoria_id', $subarvore)->where('origem', '!=', 'legado')->select('produto_id')));
        }
    }

    /** `exclusivo` (tem segmento) em cada linha da tabela, numa query só. */
    protected function aposLista($registros): void
    {
        $registros->loadCount('Segmentos');
        $registros->each->append('exclusivo')->each->makeVisible('codigo');
    }

    private function arvore(): CategoriaArvoreService
    {
        return app(CategoriaArvoreService::class);
    }

    /** Nós (qualquer grupo) ligados ao produto, além do tipo principal. */
    public function categorias($id)
    {
        $produto = Produto::find($id);

        abort_if(! $produto, 404);

        // Informativo: a subcategoria antiga do produto (a atual, se ele ainda mora nela; senão a do vínculo `legado`).
        $atual = Categoria::find($produto->categoria_id);
        $antiga = $atual?->parent_id ? $atual : Categoria::find(DB::table('categoria_produto')->where('produto_id', $produto->id)->where('origem', 'legado')->value('categoria_id'));

        return response()->json(['categoria_antiga' => $antiga ? ['id' => $antiga->id, 'title' => $antiga->title, 'slug' => $antiga->slug] : null, 'categoria_id' => $produto->categoria_id, // `legado` = subcategoria de onde a migração tirou o produto (só rollback): não é vínculo do produto.
            'categoria_ids' => $produto->Nos()->wherePivot('origem', '!=', 'legado')->pluck('categorias.id')]);
    }

    /**
     * Vínculo produto↔nós (ADR 0022; par do `/segmentos`). Lista vazia desliga os nós extras; o tipo principal
     * (`categoria_id`) segue no PUT do produto. Segmento herdado entra/sai junto.
     */
    public function vincularCategorias($id, Request $request)
    {
        $produto = Produto::find($id);

        abort_if(! $produto, 404);

        $request->validate([
            'categoria_ids' => ['present', 'array'],
            'categoria_ids.*' => ['integer', Rule::exists('categorias', 'id')->whereNull('deleted_at')],
        ]);

        $svc = $this->arvore();
        $antes = $svc->nosDosProdutos([$produto->id])[$produto->id];
        $gravados = $svc->vincular($produto, $request->input('categoria_ids'));
        $svc->sincronizarSegmentos($produto, $antes);

        return response()->json(['message' => 'Categorias do produto atualizadas', 'categoria_ids' => $gravados]);
    }

    private function priceToFloat($value)
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = str_replace('.', '', $value);

        return str_replace(',', '.', $value);
    }
}
