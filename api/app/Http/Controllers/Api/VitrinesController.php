<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;
use Illuminate\Http\Request;

class VitrinesController extends Controller
{
    public function banners()
    {
        $banners = Banner::query()
            ->with('Foto')
            ->ativo()
            ->get();

        return response()->json([
            'data' => $banners,
        ]);
    }

    public function produtos(Request $request, CategoriaArvoreService $arvore)
    {
        $query = Produto::query()
            ->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo'])
            ->withCount('Segmentos')
            ->vivo()
            // Auth opcional (ADR 0015): sem token → só abertos; com token → abertos +
            // exclusivos dos Segmentos do Cliente. Rota fora do grupo `auth:sanctum`
            // de propósito — o convidado continua servido normalmente.
            ->visivelPara($request->user('sanctum'));

        // Categoria-pai agrupa filhas (ADR 0021); o movido pelo --finalizar segue achável pela subcategoria antiga.
        if ($request->filled('categoria_id')) {
            $arvore->filtrarPorCategoria($query, $request->integer('categoria_id'), null);
        }

        if ($request->filled('categoria_slug')) {
            $arvore->filtrarPorCategoria($query, null, $request->string('categoria_slug')->value());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->value();
            $tokens = array_values(array_filter(
                preg_split('/\s+/u', trim($search)),
                fn ($token) => $token !== '',
            ));
            $codigo = preg_replace('/\D+/', '', $search);

            if ($tokens || $codigo !== '') {
                $query->where(function ($builder) use ($tokens, $codigo) {
                    $builder->where(function ($titulo) use ($tokens) {
                        foreach ($tokens as $token) {
                            $titulo->where('title', 'like', '%'.$token.'%');
                        }
                    });

                    if ($codigo !== '') {
                        $builder->orWhere('id', (int) $codigo);
                    }
                });
            }
        }

        $arvore->aplicarFiltros($query, $request->input('filtros', []));

        if ($request->string('scope')->value() === 'promocoes') {
            $query->whereHas('Quantidade', function ($builder) {
                $builder->whereNotNull('prev_price');
            });
        }

        if ($request->string('scope')->value() === 'lancamentos') {
            $query->orderBy('created_at', 'desc');
        } else {
            $sort = $request->string('sort')->value();
            $column = $sort === 'codigo' ? 'id' : 'title';
            $query->orderBy($column, 'asc');
        }

        $perPage = min(max((int) $request->get('per_page', 20), 1), 100);
        $produtos = $query->paginate($perPage);
        // `codigo` é interno (admin/PDF): não sai nem entra na busca pública.
        $produtos->getCollection()->each->append('exclusivo');

        return response()->json([
            'data' => $produtos->items(),
            'meta' => [
                'current_page' => $produtos->currentPage(),
                'last_page' => $produtos->lastPage(),
                'per_page' => $produtos->perPage(),
                'total' => $produtos->total(),
            ],
        ]);
    }

    public function produto(Request $request, $id)
    {
        $produto = Produto::query()
            ->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo'])
            ->withCount('Segmentos')
            ->vivo()
            // Não-elegível (inclusive visitante) recebe 404 — ocultação sempre
            // silenciosa, não vaza nem a existência do produto (ADR 0015).
            ->visivelPara($request->user('sanctum'))
            ->find($id);

        abort_if(! $produto, 404);

        $produto->append('exclusivo');

        return response()->json([
            'data' => $produto,
        ]);
    }
}
