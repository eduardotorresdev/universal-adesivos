<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Categoria;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ProdutosController extends Controller
{
    public function index($slug = null)
    {
        // Links antigos (?marca=, ?modelo=, ?cilindrada[]=...) viram o contrato do drawer: um sistema só de filtro.
        if ($legado = $this->filtrosLegados()) {
            return redirect()->to(url()->current().'?'.http_build_query($legado), 301);
        }
        $banners = Banner::with('Foto')->ativo()->get();

        $arvore = app(CategoriaArvoreService::class);
        // Slug que não existe (nem como subcategoria antiga, desativada) é link quebrado: 404, não lista vazia.
        abort_if($slug !== null && ! Categoria::where('slug', $slug)->exists(), 404);

        // Tipo ou subcategoria: ela + filhas + os movidos dela pelo --finalizar (slug repetido: todas).
        $model = $slug === null ? Produto::query() : $arvore->filtrarPorCategoria(Produto::query(), null, $slug);
        // Auth opcional (ADR 0015): vitrine do site (Blade) passa pelo mesmo gate de exclusividade do catálogo da API.
        $produtos = $model->with('Quantidades', 'Fotos')->vivo()->visivelPara(Auth::user());
        $filtros = $this->filtros($arvore);
        $arvore->aplicarFiltros($produtos, $filtros);

        $produtos = $this->buscar($produtos);
        $produtos = $this->ordenar($produtos);

        $produtos = $produtos->paginate(20, ['*'], 'pagina');

        return view('site.home')->with(compact('produtos', 'banners', 'filtros'))->with([
            'contexto' => array_filter(['categoria_slug' => $slug]),
            'ativos' => $this->ativos($arvore, $filtros),
            'navegacao' => $slug === null ? null : $this->navegacao($arvore, $slug, $filtros),
        ]);
    }

    /**
     * Links de marca e modelo na página do tipo, no formato do drawer (`filtros[marca_moto][]`): mesma regra, mesma URL.
     * Sem contagem no rótulo: quem conta é o drawer (a contagem da navegação usa outra derivação e não bateria).
     *
     * @return array{marcas: array, modelos: array, todas: string}|null
     */
    private function navegacao(CategoriaArvoreService $arvore, string $slug, array $filtros): ?array
    {
        $tipoIds = Categoria::where('slug', $slug)->whereNull('parent_id')->pluck('id');
        if ($tipoIds->isEmpty()) {
            return null;
        }
        $marcas = collect($arvore->navegacao(Auth::user()))->whereIn('id', $tipoIds)->flatMap(fn ($t) => $t['marcas'])->unique('id')->values();
        $query = Arr::except(request()->query(), ['filtros', 'pagina']);
        $url = fn (array $f) => url()->current().(($q = http_build_query($query + ($f ? ['filtros' => $f] : []))) ? '?'.$q : '');
        $escolhidas = $filtros['marca_moto'] ?? [];
        $marca = count($escolhidas) === 1 ? $marcas->firstWhere('slug', $escolhidas[0]) : null;
        $link = fn (string $faceta, array $no, array $base) => ['title' => $no['title'], 'url' => $url(self::podar([$faceta => [$no['slug']]] + $base)),
            'ativo' => ($filtros[$faceta] ?? []) === [$no['slug']]];

        return [
            'todas' => $url(self::podar(Arr::except($filtros, 'marca_moto'))),
            'marcas' => $marcas->map(fn ($m) => $link('marca_moto', $m, $filtros))->all(),
            'modelos' => $marca ? collect($marca['modelos'])->map(fn ($m) => $link('modelo_moto', $m, $filtros))->all() : [],
        ];
    }

    /**
     * Chips dos filtros aplicados, acima da grade: rótulo + link que tira só aquele (com a cascata: tirar a marca tira
     * o modelo) e o "Limpar tudo". Volta à 1ª página.
     *
     * @return array{chips: array<int, array{label: string, url: string}>, limpar: string}|null
     */
    private function ativos(CategoriaArvoreService $arvore, array $filtros): ?array
    {
        if (! $filtros) {
            return null;
        }
        $query = Arr::except(request()->query(), ['filtros', 'pagina']);
        $url = fn (array $f) => url()->current().(($q = http_build_query($query + ($f ? ['filtros' => $f] : []))) ? '?'.$q : '');
        $chips = [];
        foreach ($filtros as $faceta => $slugs) {
            foreach ($slugs as $slug) {
                $sem = $filtros;
                $sem[$faceta] = array_values(array_diff($slugs, [$slug]));
                $chips[] = ['label' => $arvore->rotuloDaOpcao($faceta, $slug) ?? $slug, 'url' => $url(self::podar(array_filter($sem)))];
            }
        }

        return ['chips' => $chips, 'limpar' => $url([])];
    }

    /** Tira a faceta cujo pai (`depends_on`) ficou sem seleção, em cascata, como o drawer. */
    private static function podar(array $filtros): array
    {
        do {
            $antes = count($filtros);
            $filtros = array_filter($filtros, fn ($_, $faceta) => ! ($pai = CategoriaArvoreService::FACETAS[$faceta][2]) || isset($filtros[$pai]), ARRAY_FILTER_USE_BOTH);
        } while (count($filtros) !== $antes);

        return $filtros;
    }

    /**
     * `filtros[faceta][]=slug` da URL, só com o que existe (link antigo com slug apagado não dá 422 nem lista vazia) e
     * sem faceta cujo pai (`depends_on`) ficou sem seleção, como a cascata do drawer.
     */
    private function filtros(CategoriaArvoreService $arvore): array
    {
        $out = [];
        foreach ((array) request()->query('filtros', []) as $faceta => $slugs) {
            foreach (array_unique(array_filter(Arr::flatten(Arr::wrap($slugs)), 'is_string')) as $slug) {
                try {
                    $arvore->selecao([$faceta => [$slug]]);
                    $out[$faceta][] = $slug;
                } catch (ValidationException) {
                }
            }
        }

        return self::podar($out);
    }

    /** `?marca=honda&modelo=biz&cilindrada[]=160` (navegação antiga) → `filtros[...]`; null se não há parâmetro antigo. */
    private function filtrosLegados(): ?array
    {
        $antigos = ['marca' => 'marca_moto', 'modelo' => 'modelo_moto', 'cilindrada' => 'cilindrada', 'ano' => 'ano', 'acabamento' => 'acabamento', 'tema' => 'tema'];
        $query = request()->query();
        if (! array_intersect_key($query, $antigos)) {
            return null;
        }
        foreach ($antigos as $antigo => $faceta) {
            foreach (array_filter(Arr::flatten(Arr::wrap($query[$antigo] ?? [])), 'is_string') as $slug) {
                $query['filtros'][$faceta][] = $slug;
            }
            unset($query[$antigo]);
        }

        return $query;
    }

    private function buscar($query)
    {
        $busca = request()->input('busca');

        if (is_numeric($busca)) {
            return $query->where('id', $busca);
        }

        if ($busca) {
            return $query->where('title', 'like', "%$busca%");
        }

        return $query;
    }

    private function ordenar($query)
    {
        $tipos = [
            'codigo' => 'id',
            'nome' => 'title',
        ];

        $ordem = request()->input('ordenar-por', 'nome');

        if ($ordem) {
            return $query->orderBy(
                isset($tipos[$ordem]) ? $tipos[$ordem] : 'title',
                'asc'
            );
        }

        return $query;
    }

    public function promocoes()
    {
        $banners = Banner::with('Foto')->ativo()->get();

        $model = new Produto;
        $produtos = $model->with('Quantidades', 'Fotos')->ativo()
            ->visivelPara(Auth::user())
            ->whereHas('Quantidade', function ($q) {
                $q->whereNotNull('prev_price');
            });

        $produtos = $this->buscar($produtos);
        $produtos = $this->ordenar($produtos);

        $produtos = $produtos->paginate(20, ['*'], 'pagina');

        return view('site.home')->with(compact('produtos', 'banners'));
    }

    public function lancamentos()
    {
        $banners = Banner::with('Foto')->ativo()->get();

        $model = new Produto;
        $produtos = $model->with('Quantidades', 'Fotos')->ativo()
            ->visivelPara(Auth::user())
            ->orderBy('created_at', 'desc');

        $produtos = $this->buscar($produtos);

        $produtos = $produtos->paginate(20, ['*'], 'pagina');

        return view('site.home')->with(compact('produtos', 'banners'));
    }
}
