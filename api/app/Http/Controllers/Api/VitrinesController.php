<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Categoria;
use App\Models\Produto;
use App\Services\FiltroQueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function categorias(Request $request)
    {
        $categorias = Categoria::query()
            ->with('Foto')
            ->ativo()
            ->vitrine()
            // Auth opcional, como em `produtos` (ADR 0015).
            ->visivelPara($request->user('sanctum'))
            ->orderBy('title', 'asc')
            ->get();

        return response()->json([
            'data' => $categorias,
        ]);
    }

    public function produtos(Request $request, FiltroQueryBuilder $filtroQueryBuilder)
    {
        $query = Produto::query()
            ->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo'])
            ->withCount('Segmentos')
            ->vivo()
            // Auth opcional (ADR 0015): sem token → só abertos; com token → abertos +
            // exclusivos dos Segmentos do Cliente. Rota fora do grupo `auth:sanctum`
            // de propósito — o convidado continua servido normalmente.
            ->visivelPara($request->user('sanctum'));

        if ($request->filled('categoria_id')) {
            // Categoria-pai agrupa filhas: o produto mora na filha (ADR 0021).
            $this->daCategoria($query, Categoria::idsComFilhas(collect([$request->integer('categoria_id')])));
        }

        if ($request->filled('categoria_slug')) {
            $categoriaSlug = $request->string('categoria_slug')->value();
            $this->daCategoria($query, Categoria::idsComFilhas(Categoria::where('slug', $categoriaSlug)->pluck('id')));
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

        $filtroQueryBuilder->aplicar($query, $request->input('filtros', []));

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

    /**
     * Produto mora na categoria dele (ou na filha); o que a migração da árvore moveu para o tipo-pai continua
     * achável pela subcategoria antiga (vínculo `legado`), como antes.
     */
    private function daCategoria($query, array $ids): void
    {
        $query->where(fn ($q) => $q->whereIn('produtos.categoria_id', $ids)
            ->orWhereIn('produtos.id', DB::table('categoria_produto')->where('origem', 'legado')->whereIn('categoria_id', $ids)->select('produto_id')));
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
