<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class AreaDoClienteController extends Controller
{
    public function index()
    {
        $usuario = Auth::getUser();

        $pedidos = $usuario->pedidos()
            ->orderBy('id', 'desc')
            ->get();

        return view('site.area-do-cliente', compact('pedidos'));
    }
}
