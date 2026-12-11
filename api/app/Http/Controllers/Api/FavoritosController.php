<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Favorito;
use App\Models\Produto;
use App\Models\Usuario;
use Illuminate\Http\Request;

class FavoritosController extends Controller
{
    private const CATALOGO_RELATIONS = [
        'Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo',
    ];

    public function index(Request $request)
    {
        $produtos = $this->favoritos($request->user());

        return response()->json([
            'data' => $produtos,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'produto_id' => ['required', 'integer'],
        ]);

        // Produto morto/inativo/exclusivo inacessível não vira favorito.
        abort_unless(
            Produto::query()->vivo()->visivelPara($request->user())->whereKey($data['produto_id'])->exists(),
            404,
        );

        Favorito::firstOrCreate(
            ['usuario_id' => $request->user()->id, 'produto_id' => $data['produto_id']],
            ['created_at' => now()],
        );

        return response()->json([
            'data' => $this->favoritos($request->user()),
        ], 201);
    }

    public function destroy(Request $request, $produto_id)
    {
        Favorito::query()
            ->where('usuario_id', $request->user()->id)
            ->where('produto_id', $produto_id)
            ->delete();

        return response()->json([
            'data' => $this->favoritos($request->user()),
        ]);
    }

    public function sync(Request $request)
    {
        $data = $request->validate([
            'produto_ids' => ['present', 'array'],
            'produto_ids.*' => ['integer'],
        ]);

        $usuarioId = $request->user()->id;

        // Só produtos vivos e existentes (SoftDeletes esconde os mortos) E visíveis
        // ao Cliente (ADR 0015) — id de exclusivo não-elegível vindo do buffer do
        // convidado não persiste favorito morto.
        $validos = Produto::query()
            ->whereIn('id', $data['produto_ids'])
            ->vivo()
            ->visivelPara($request->user())
            ->pluck('id');

        foreach ($validos as $produtoId) {
            Favorito::firstOrCreate(
                ['usuario_id' => $usuarioId, 'produto_id' => $produtoId],
                ['created_at' => now()],
            );
        }

        return response()->json([
            'data' => $this->favoritos($request->user()),
        ]);
    }

    /**
     * Favorito exclusivo que o Cliente perdeu acesso (Segmento removido/desativado)
     * some da lista, silenciosamente — mesmo tratamento de produto morto (ADR 0015).
     */
    private function favoritos(Usuario $usuario)
    {
        return Produto::query()
            ->with(self::CATALOGO_RELATIONS)
            ->join('favoritos', 'favoritos.produto_id', '=', 'produtos.id')
            ->where('favoritos.usuario_id', $usuario->id)
            ->vivo()
            ->visivelPara($usuario)
            ->orderBy('favoritos.created_at', 'desc')
            ->select('produtos.*')
            ->withCount('Segmentos')
            ->get()
            ->each->append('exclusivo');
    }
}
