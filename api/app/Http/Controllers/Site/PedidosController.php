<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Pedido;

class PedidosController extends Controller
{
    public function realizado()
    {
        $pedidoId = session()->get('pedidoId');

        if (! $pedidoId) {
            return redirect()->route('area-do-cliente');
        }

        $pedido = Pedido::find($pedidoId);

        return view('site.realizado')->with(compact('pedido'));
    }
}
