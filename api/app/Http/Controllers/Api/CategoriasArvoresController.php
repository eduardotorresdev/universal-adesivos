<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Foto;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Categorias = nós da árvore (ADR 0022). Único CRUD de categorias; o público legado (`/api/categorias`, `/api/filtros`) sai na PR do app novo. */
class CategoriasArvoresController extends Controller
{
    // Permissões do menu Categorias do CMS (PermissoesAction lê estes metadados; eram do CategoriasController).
    public $name = 'categorias';

    public $label = 'Categorias';

    public $permissions = ['create', 'edit', 'delete', 'list', 'view'];

    public function __construct(private CategoriaArvoreService $arvore)
    {
    }

    /** Navegação Tipo > Marca > Modelo do que o cliente (ou visitante) vê; auth opcional, gate de exclusividade (0015). */
    public function index(Request $request)
    {
        return response()->json(['data' => $this->arvore->navegacao($request->user('sanctum'))]);
    }

    /**
     * Produtos do nó (tipo, marca, modelo, cilindrada, ano...). `tipo_id` restringe o caminho Tipo > Marca > Modelo.
     * Mesmo payload de `/api/produtos`, mesmos cortes (vivo + gate de exclusividade).
     */
    public function produtos(Request $request, int $id)
    {
        $request->validate(['tipo_id' => ['sometimes', 'integer'], 'per_page' => ['sometimes', 'integer'], 'sort' => ['sometimes', 'string']]);
        $no = Categoria::withoutGlobalScope('grupo')->where('status_id', 1)->find($id);
        abort_if(! $no, 404);

        $cliente = $request->user('sanctum');
        $ids = $this->arvore->produtoIdsNavegacao($no, $cliente, $request->filled('tipo_id') ? $request->integer('tipo_id') : null);

        $produtos = Produto::query()
            ->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo'])
            ->withCount('Segmentos')
            ->vivo()
            ->visivelPara($cliente)
            ->whereIn('produtos.id', $ids)
            ->ordenado($request->input('sort'))
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));
        $produtos->getCollection()->each->append('exclusivo');

        return response()->json([
            'data' => $produtos->items(),
            'meta' => ['current_page' => $produtos->currentPage(), 'last_page' => $produtos->lastPage(), 'per_page' => $produtos->perPage(), 'total' => $produtos->total()],
        ]);
    }

    /** Facetas do drawer do app (tipo, marca, modelo, cilindrada, ano, cor, acabamento, tema); `include_disabled` só para admin. */
    public function facetas(Request $request)
    {
        $cliente = $request->user('sanctum');

        return response()->json(['data' => $this->arvore->facetas($cliente, $request->boolean('include_disabled') && (int) $cliente?->tipo_id === 1)]);
    }

    /** Contagens ao vivo do drawer: total, amostra e quantos produtos cada opção daria, para a seleção `filtros[faceta][]=slug`. */
    public function contagens(Request $request)
    {
        $base = $this->baseDaTela($request)->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo']);

        return response()->json(['data' => $this->arvore->contagens($base, $request->input('filtros', []), min(max($request->integer('preview_limit', 8), 1), 20))]);
    }

    /**
     * Barra Marca › Modelo › Ano do catálogo (categorização v2): linhas com a contagem de cada aba, o caminho escolhido e
     * se há cilindrada/cor/acabamento/tema para o botão Filtros. Mesma base (tela) e mesmos filtros de /contagens.
     */
    public function barras(Request $request)
    {
        $filtros = $request->input('filtros', []);
        $this->arvore->selecao($filtros); // faceta ou slug inválido: 422, como /contagens
        $filtros = collect($filtros)->map(fn ($v) => array_values(array_map('strval', Arr::flatten(Arr::wrap($v)))))->filter()->all();

        $barra = $this->arvore->barra($this->baseDaTela($request), $filtros);
        // Fora de um tipo (nenhum ou vários), o drawer tem o tipo: o botão Filtros fica, como no site.
        $umTipo = $request->filled('categoria_id') || $request->filled('categoria_slug') || count($filtros['tipo_produto'] ?? []) === 1;
        $barra['filtros_extras'] = $barra['filtros_extras'] || ! $umTipo;

        return response()->json(['data' => $barra]);
    }

    /** Produtos vivos visíveis + o contexto da tela (categoria, busca, promoções), antes dos filtros. */
    private function baseDaTela(Request $request): Builder
    {
        $request->validate(['categoria_id' => ['sometimes', 'integer'], 'preview_limit' => ['sometimes', 'integer']]);
        $base = Produto::query()->vivo()
            ->visivelPara($request->user('sanctum')); // mesmo gate da listagem (ADR 0015): contagem não revela exclusivo
        if ($request->filled('categoria_id')) {
            $this->arvore->filtrarPorCategoria($base, $request->integer('categoria_id'), null);
        }
        if ($request->filled('categoria_slug')) {
            $this->arvore->filtrarPorCategoria($base, null, $request->string('categoria_slug')->value());
        }
        if ($request->filled('search')) {
            $base->where('title', 'like', '%'.$request->string('search')->value().'%');
        }
        if ($request->string('scope')->value() === 'promocoes') {
            $base->whereHas('Quantidade', fn ($q) => $q->whereNotNull('prev_price'));
        }

        return $base;
    }

    /** Admin: todos os nós (lista plana por `parent_id`) com a explicação de visibilidade (T3: "N produtos, todos exclusivos de X"). */
    public function nos(Request $request)
    {
        $request->validate(['grupo' => ['sometimes', 'in:'.implode(',', Categoria::GRUPOS)]]);

        return response()->json(['data' => $this->arvore->nosParaAdmin($request->input('grupo'))]);
    }

    // ------------------------------------------------------------------ CRUD de nós (admin)
    // Único CRUD de categorias do CMS. Tipo: até 2 níveis, foto opcional, slug único entre os tipos. Moto: marca > modelo.
    // Grupos planos (cilindrada, ano, acabamento, tema): 1 nível, com intervalo (ano) no metadata. Cor é da variante do produto.

    private const GRUPOS_EDITAVEIS = ['tipo', 'moto', 'cilindrada', 'ano', 'acabamento', 'tema'];

    public function storeNo(Request $request)
    {
        if ($request->input('grupo') === Categoria::GRUPO_TIPO) {
            return $this->storeTipo($request);
        }
        $d = $request->validate([
            'grupo' => ['required', 'in:'.implode(',', self::GRUPOS_EDITAVEIS)],
            'papel' => ['required_if:grupo,moto', 'nullable', 'in:marca,modelo'],
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'status_id' => ['required', 'in:1,2'],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'parent_id' => ['nullable', 'integer'],
            ...$this->regrasDeDetalhe($request),
        ]);
        $d['slug'] = $d['slug'] ?? $this->slugPadrao($d);
        $modelo = $d['grupo'] === 'moto' && ($d['papel'] ?? null) === 'modelo';

        if ($modelo) {
            $marca = Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->whereNull('parent_id')->find($d['parent_id'] ?? 0);
            if (! $marca) {
                throw ValidationException::withMessages(['parent_id' => 'Todo modelo precisa de uma marca (parent_id de uma marca existente).']);
            }
        } elseif (! empty($d['parent_id'])) {
            throw ValidationException::withMessages(['parent_id' => 'Só o modelo de moto tem pai (a marca).']);
        }
        if ($d['slug'] === '') {
            throw ValidationException::withMessages(['title' => 'O título não gera um endereço válido.']);
        }
        if (Categoria::withoutGlobalScope('grupo')->where('grupo', $d['grupo'])->where('slug', $d['slug'])->exists()) {
            throw ValidationException::withMessages(['title' => 'Já existe um item com este nome/endereço neste grupo.']);
        }
        if (Categoria::withoutGlobalScope('grupo')->onlyTrashed()->where('grupo', $d['grupo'])->where('slug', $d['slug'])->exists()) {
            throw ValidationException::withMessages(['title' => 'Este endereço já foi usado por um item apagado; escolha outro nome.']);
        }
        $no = $this->arvore->criarNoDeFiltro($d);

        return response()->json(['message' => 'Item cadastrado com sucesso', 'data' => $this->resumo($no)]);
    }

    public function updateNo(Request $request, int $id)
    {
        if ($tipo = Categoria::find($id)) {
            return $this->updateTipo($request, $tipo);
        }
        $no = $this->arvore->noDeFiltro($id);
        abort_if(! $no, 404);

        $d = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'status_id' => ['required', 'in:1,2'],
            'ordem' => ['nullable', 'integer', 'min:0'],
            ...$this->regrasDeDetalhe($request, $no->grupo),
        ]);
        $pai = $this->novoPai($request, $no);

        $atualizado = DB::transaction(function () use ($no, $d, $pai) {
            $no = $this->arvore->atualizarNoDeFiltro($no, $d);
            $this->mover($no, $pai, $d['ordem'] ?? null);

            return $no->fresh();
        });

        return response()->json(['message' => 'Item atualizado com sucesso', 'data' => $this->resumo($atualizado)]);
    }

    /**
     * Pai pedido no PUT (`parent_id`; ausente = não muda, devolve o atual). Mesmas regras de forma da criação:
     * tipo em até 2 níveis e sem ganhar pai se já tem filhos; modelo sob uma marca; marca e grupos planos sem pai;
     * nunca o próprio nó nem um descendente; o pai é do mesmo grupo.
     */
    private function novoPai(Request $request, Categoria $no): ?int
    {
        if (! $request->exists('parent_id')) {
            return $no->parent_id === null ? null : (int) $no->parent_id;
        }
        $request->validate(['parent_id' => ['nullable', 'integer']]);
        $paiId = $request->input('parent_id') === null ? null : $request->integer('parent_id');
        $falha = fn (string $m) => throw ValidationException::withMessages(['parent_id' => $m]);
        $pai = null;
        if ($paiId !== null) {
            if (in_array($paiId, $this->arvore->descendentes([$no->id]), true)) {
                $falha('Um item não pode ser filho de si mesmo nem de um descendente.');
            }
            $pai = Categoria::withoutGlobalScope('grupo')->find($paiId);
            if (! $pai || $pai->grupo !== $no->grupo) {
                $falha('O pai precisa ser do mesmo grupo.');
            }
        }
        $temFilhos = Categoria::withoutGlobalScope('grupo')->where('parent_id', $no->id)->exists();
        match (true) {
            $no->grupo === Categoria::GRUPO_TIPO && $pai && $pai->parent_id !== null => $falha('O pai precisa ser um tipo de 1º nível (no máximo 2 níveis).'),
            $no->grupo === Categoria::GRUPO_TIPO && $pai && $temFilhos => $falha('Um item que tem filhos não pode ganhar pai.'),
            $no->grupo === 'moto' && $no->parent_id !== null && (! $pai || $pai->parent_id !== null) => $falha('O modelo precisa de uma marca como pai.'),
            $no->grupo !== Categoria::GRUPO_TIPO && $no->parent_id === null && $pai !== null => $falha('Este item não tem pai.'),
            default => null,
        };

        return $paiId;
    }

    /** Troca o pai (fim da fila do novo pai, salvo `ordem`) e recalcula o segmento herdado dos produtos da subárvore. */
    private function mover(Categoria $no, ?int $paiId, ?int $ordem): void
    {
        if ($paiId === ($no->parent_id === null ? null : (int) $no->parent_id)) {
            return;
        }
        $afetados = $this->arvore->produtoIdsDoNo($no->id)->all();
        $antes = $this->arvore->nosDosProdutos($afetados);
        $no->forceFill([
            'parent_id' => $paiId,
            'ordem' => $ordem ?? ((int) Categoria::withoutGlobalScope('grupo')->where('grupo', $no->grupo)->where('parent_id', $paiId)->max('ordem') + 1),
        ])->save();
        $this->arvore->esquecer();
        foreach (Produto::query()->whereIn('id', $afetados)->get() as $produto) {
            $this->arvore->sincronizarSegmentos($produto, $antes[$produto->id] ?? []);
        }
    }

    public function destroyNo(int $id)
    {
        $no = Categoria::find($id) ?? $this->arvore->noDeFiltro($id);
        abort_if(! $no, 404);

        if ($filhos = Categoria::withoutGlobalScope('grupo')->where('parent_id', $id)->count()) {
            return response()->json(['message' => 'Este item tem '.$filhos.($filhos === 1 ? ' item filho' : ' itens filhos').'. Apague os filhos antes.'], 422);
        }
        if ($trava = $this->arvore->travaDeExclusao($no)) {
            return response()->json(['message' => $trava], 422);
        }
        $no->grupo === Categoria::GRUPO_TIPO ? $no->delete() : $this->arvore->excluirNoDeFiltro($no);
        $this->arvore->esquecer();

        return response()->json(['message' => 'Registro removido com sucesso']);
    }

    /** Tipo novo: 1º nível ou filho de um tipo de 1º nível (no máximo 2 níveis, ADR 0021). */
    private function storeTipo(Request $request)
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'status_id' => ['required', 'in:1,2'],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'parent_id' => ['nullable', 'integer'],
            'foto_id' => ['nullable', 'integer', 'exists:fotos,id'],
        ]);
        $pai = null;
        if (! empty($d['parent_id'])) {
            $pai = Categoria::find($d['parent_id']);
            if (! $pai || $pai->parent_id !== null) {
                throw ValidationException::withMessages(['parent_id' => 'O tipo pai precisa ser de 1º nível (no máximo 2 níveis).']);
            }
        }
        $slug = Str::slug($d['title']);
        if ($slug === '') {
            throw ValidationException::withMessages(['title' => 'O título não gera um endereço válido.']);
        }
        // O site resolve /categorias/{slug} sem pai: o slug é único entre todos os tipos.
        if (Categoria::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['title' => 'Já existe um tipo com este nome (o endereço seria o mesmo).']);
        }
        $no = Categoria::create([
            'title' => $d['title'], 'slug' => $slug, 'status_id' => $d['status_id'], 'parent_id' => $pai?->id,
            'ordem' => $d['ordem'] ?? ((int) Categoria::where('parent_id', $pai?->id)->max('ordem') + 1),
        ]);
        $this->salvarFoto($no, $d['foto_id'] ?? null);
        $this->arvore->esquecer();

        return response()->json(['message' => 'Item cadastrado com sucesso', 'data' => $this->resumo($no->fresh())]);
    }

    /** Título, situação, ordem, foto e pai (mover). O slug não muda (o site e o onboarding apontam para ele). */
    private function updateTipo(Request $request, Categoria $no)
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'status_id' => ['required', 'in:1,2'],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'foto_id' => ['nullable', 'integer', 'exists:fotos,id'],
        ]);
        $pai = $this->novoPai($request, $no);
        $repetido = Categoria::where('title', $d['title'])->where('id', '!=', $no->id)
            ->where(fn ($q) => $pai ? $q->where('parent_id', $pai) : $q->whereNull('parent_id'))->exists();
        if ($repetido) {
            throw ValidationException::withMessages(['title' => 'Já existe um tipo com este nome neste nível.']);
        }
        DB::transaction(function () use ($no, $d, $pai) {
            $no->update(array_filter($d, fn ($v, $k) => $k !== 'foto_id' && $v !== null, ARRAY_FILTER_USE_BOTH));
            $this->salvarFoto($no, $d['foto_id'] ?? null);
            $this->mover($no, $pai, $d['ordem'] ?? null);
            $this->arvore->esquecer();
        });

        return response()->json(['message' => 'Item atualizado com sucesso', 'data' => $this->resumo($no->fresh())]);
    }

    private function salvarFoto(Categoria $no, ?int $fotoId): void
    {
        if ($fotoId && ($foto = Foto::find($fotoId))) {
            $no->Foto()->save($foto);
        }
    }

    /** ano_inicio/ano_fim (ano). `$grupo` null = lê do request (criação). */
    private function regrasDeDetalhe(Request $request, ?string $grupo = null): array
    {
        $grupo ??= $request->input('grupo');

        return match ($grupo) {
            'ano' => [
                'ano_inicio' => ['nullable', 'integer', 'between:1900,2100', 'required_without:ano_fim'],
                'ano_fim' => ['nullable', 'integer', 'between:1900,2100', 'required_without:ano_inicio', function ($attr, $v, $fail) use ($request) {
                    $i = $request->input('ano_inicio');
                    if ($v !== null && $i !== null && $i !== '' && (int) $v < (int) $i) {
                        $fail('O ano final deve ser maior ou igual ao inicial.');
                    }
                }],
            ],
            default => [],
        };
    }

    /** Mesmo padrão dos anos existentes: 2008, ate-2017, 2018-acima, 2009-2010. */
    private function slugPadrao(array $d): string
    {
        if ($d['grupo'] !== 'ano') {
            return Str::slug($d['title']);
        }
        $i = $d['ano_inicio'] ?? null;
        $f = $d['ano_fim'] ?? null;

        return match (true) {
            $i !== null && $f !== null => $i === $f ? (string) $i : "$i-$f",
            $f !== null => "ate-$f",
            default => "$i-acima",
        };
    }

    private function resumo(Categoria $no): array
    {
        return $no->only(['id', 'parent_id', 'grupo', 'slug', 'title', 'status_id', 'ordem', 'metadata', 'legado_ref']);
    }
}
