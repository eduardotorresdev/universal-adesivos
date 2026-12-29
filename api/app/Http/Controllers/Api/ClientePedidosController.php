<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Support\CatalogoIos;
use Illuminate\Http\Request;

class ClientePedidosController extends Controller
{
    public function index(Request $request)
    {
        $pedidos = Pedido::query()
            ->with(['statusEventos', 'Produtos.Fotos'])
            ->where('usuario_id', $request->user()->id)
            ->orderBy('id', 'desc')
            ->get();

        // `codigo` é interno: não vai para o cliente.
        $pedidos->each(fn ($pedido) => $pedido->Produtos->each->makeHidden('codigo'));

        CatalogoIos::semFotosOcultas($pedidos->flatMap->Produtos);

        return response()->json([
            'data' => $pedidos,
        ]);
    }
}
