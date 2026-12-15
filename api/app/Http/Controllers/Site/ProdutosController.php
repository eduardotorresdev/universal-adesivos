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
        // Relações que o card usa (o tipo e o rótulo da embalagem): sem elas, uma query por card.
        $produtos = $model->with('Quantidades.QuantidadeTipo', 'Fotos', 'Categoria')->vivo()->visivelPara(Auth::user());
        $filtros = $this->filtros($arvore);
        $produtos = $this->buscar($produtos);
        // Barra Marca › Modelo › Ano em toda listagem (tipo, "Todos tipos" e busca; não na busca por código), contada
        // sobre a mesma base da lista (antes dos filtros): o filtro por moto fica sempre na barra, nunca no drawer.
        $barra = ! is_numeric(request()->query('busca')) ? $this->barra($arvore, $produtos, $filtros, $slug) : null;
        $arvore->aplicarFiltros($produtos, $filtros);

        $produtos = $this->ordenar($produtos);

        $produtos = $produtos->paginate(20, ['*'], 'pagina');

        return view('site.home')->with(compact('produtos', 'banners', 'filtros'))->with([
            'contexto' => array_filter(['categoria_slug' => $slug]),
            'ativos' => $this->ativos($arvore, $filtros, $barra !== null),
            'barra' => $barra,
        ]);
    }

    /** URL da listagem atual com outra seleção (mantém busca e ordenação; volta à 1ª página). */
    private static function url(array $filtros): string
    {
        $query = Arr::except(request()->query(), ['filtros', 'pagina']) + ($filtros ? ['filtros' => $filtros] : []);

        // `filtros[marca_moto][]=x`, não `[0]=x`: a mesma URL do submit do drawer (uma URL por página, bom para o SEO).
        return url()->current().($query ? '?'.preg_replace('/%5B\d+%5D/', '%5B%5D', http_build_query($query)) : '');
    }

    /** Linhas da barra com o href de cada aba e o caminho "Tipo › Marca › Modelo › Ano" (cada item leva àquele nível). */
    private function barra(CategoriaArvoreService $arvore, $produtos, array $filtros, ?string $slug): array
    {
        $barra = $arvore->barra(clone $produtos, $filtros);
        $nivel = fn (string $faceta, ?string $escolha) => self::url(self::podar(Arr::except($filtros, [$faceta, ...CategoriaArvoreService::abaixo($faceta)])
            + ($escolha === null ? [] : [$faceta => [$escolha]])));
        foreach ($barra['linhas'] as &$linha) {
            foreach ($linha['opcoes'] as &$o) {
                $o['url'] = $nivel($linha['faceta'], $o['slug']);
            }
        }
        unset($linha, $o);
        $busca = trim((string) request()->query('busca'));
        $raiz = match (true) {
            $slug !== null => Categoria::where('slug', $slug)->value('title') ?? $slug,
            $busca !== '' => "Busca \"{$busca}\"",
            default => 'Todos os tipos',
        };
        // Fora de um tipo, o drawer tem o tipo: o botão Filtros fica.
        $barra['filtros_extras'] = $barra['filtros_extras'] || $slug === null;
        $barra['caminho'] = [
            ['label' => $raiz, 'url' => $nivel('marca_moto', null)],
            ...array_map(fn ($c) => ['label' => $c['label'], 'url' => $nivel($c['faceta'], $c['slug'])], $barra['caminho']),
        ];

        return $barra;
    }

    /** Chips dos filtros aplicados. Com a barra na tela, marca/modelo/ano ficam nela (e no caminho), não em chip. */
    private function ativos(CategoriaArvoreService $arvore, array $filtros, bool $comBarra): ?array
    {
        $fixos = $comBarra ? Arr::only($filtros, CategoriaArvoreService::BARRA) : [];
        $chipaveis = array_diff_key($filtros, $fixos);
        if (! $chipaveis) {
            return null;
        }
        $chips = [];
        foreach ($chipaveis as $faceta => $slugs) {
            foreach ($slugs as $slug) {
                $sem = $filtros;
                $sem[$faceta] = array_values(array_diff($slugs, [$slug]));
                $chips[] = ['label' => $arvore->rotuloDaOpcao($faceta, $slug) ?? $slug, 'url' => self::url(self::podar(array_filter($sem)))];
            }
        }

        return ['chips' => $chips, 'limpar' => self::url($fixos)];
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
