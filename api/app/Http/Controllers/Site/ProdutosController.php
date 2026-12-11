<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Categoria;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProdutosController extends Controller
{
    public function index($slug = null)
    {
        $banners = Banner::with('Foto')->ativo()->get();

        $arvore = app(CategoriaArvoreService::class);
        // Árvore Tipo > Marca > Modelo só depois da migração (ADR 0022); antes, o comportamento de sempre.
        $migrada = $arvore->estado(CategoriaArvoreService::ESTADO_MIGRADA);
        // Slug pode se repetir entre categorias (o CMS não impedia): lista todas, e as filhas ativas de cada (ADR 0021).
        $categorias = Categoria::where('slug', $slug)->get();
        $categoriaIds = $categorias->pluck('id');
        $navegacao = null;

        if ($migrada && $categorias->isNotEmpty() && $categorias->every(fn ($c) => ! $c->parent_id)) {
            // Tipo de 1º nível: lista pela derivação da árvore (inclui produtos de subcategorias antigas) e filtra por marca/modelo.
            [$ids, $navegacao] = $this->porArvore($arvore, $categorias);
            $model = Produto::whereIn('produtos.id', $ids);
        } else {
            $ids = Categoria::idsComFilhas($categoriaIds);
            // Produto movido da subcategoria para o tipo-pai pelo --finalizar continua achável pela página dela (vínculo `legado`).
            $model = $categoriaIds->isNotEmpty()
                ? Produto::where(fn ($q) => $q->whereIn('categoria_id', $ids)
                    ->orWhereIn('produtos.id', DB::table('categoria_produto')->where('origem', 'legado')->whereIn('categoria_id', $ids)->select('produto_id')))
                : new Produto;
        }
        $produtos = $model->with('Quantidades', 'Fotos')->whereHas('Categoria', function ($query) {
            $query->where('status_id', 1);
        })
            ->ativo()
            // Auth opcional (ADR 0015): vitrine do site (Blade) passa pelo mesmo gate
            // de exclusividade do catálogo da API — guest via `Auth::user()` null.
            ->visivelPara(Auth::user());

        $produtos = $this->buscar($produtos);
        $produtos = $this->ordenar($produtos);

        $produtos = $produtos->paginate(20, ['*'], 'pagina');

        return view('site.home')->with(compact('produtos', 'banners', 'navegacao'));
    }

    /**
     * Tipo > Marca > Modelo pela árvore (marca/modelo por slug na query) e filtros planos (cilindrada, ano,
     * acabamento, tema) por slug, OU dentro do grupo e E entre grupos.
     *
     * @return array{0: int[], 1: array}
     */
    private function porArvore(CategoriaArvoreService $arvore, $tipos): array
    {
        $cliente = Auth::user();
        $nos = $arvore->nos();
        $tipoIds = $tipos->pluck('id')->all();
        $arv = collect($arvore->navegacao($cliente))->whereIn('id', $tipoIds);
        $marcas = $arv->flatMap(fn ($t) => $t['marcas'])->unique('id')->values();
        $marca = $marcas->firstWhere('slug', request()->query('marca'));
        $modelos = $marca ? collect($marca['modelos']) : collect();
        $modelo = $modelos->firstWhere('slug', request()->query('modelo'));
        $alvo = $modelo ?? $marca;

        $ids = collect();
        foreach ($tipos as $tipo) {
            $ids = $ids->merge($alvo
                ? $arvore->produtoIdsNavegacao($nos[$alvo['id']], $cliente, $tipo->id)
                : $arvore->produtoIdsNavegacao($tipo, $cliente));
        }
        $ids = $ids->unique()->values();

        // Filtros planos: opções que existem nesse recorte e as marcadas.
        $links = DB::table('categoria_produto')->whereIn('produto_id', $ids)->where('origem', '!=', 'legado')->get(['produto_id', 'categoria_id']);
        $planos = [];
        $presentes = $links->pluck('categoria_id')->flip(); // grupos planos não têm filhos
        foreach (['cilindrada', 'ano', 'acabamento', 'tema'] as $grupo) {
            $opcoes = $nos->filter(fn ($n) => $n->grupo === $grupo && $n->status_id == 1 && isset($presentes[$n->id]))
                ->map(fn ($n) => ['slug' => $n->slug, 'title' => $n->title])->values();
            $marcados = array_filter((array) request()->query($grupo));
            if ($marcados) {
                $permitidos = $nos->filter(fn ($n) => $n->grupo === $grupo && in_array($n->slug, $marcados, true))->keys()->all();
                $ids = $ids->intersect($links->filter(fn ($l) => in_array($l->categoria_id, $permitidos, true))->pluck('produto_id'))->values();
            }
            if ($opcoes->isNotEmpty()) {
                $planos[$grupo] = ['opcoes' => $opcoes->all(), 'marcados' => array_values($marcados)];
            }
        }

        return [$ids->all(), [
            'tipo' => $tipos->first(), 'marcas' => $marcas->all(), 'marca' => $marca, 'modelos' => $modelos->all(), 'modelo' => $modelo, 'planos' => $planos,
        ]];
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
