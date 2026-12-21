<?php

namespace App\Http\Middleware;

use App\Support\Preco;
use Closure;
use Illuminate\Http\Request;

/** Define, para esta request, se o preço sai na resposta (API e site). Ver `App\Support\Preco`. */
class VisibilidadePreco
{
    public function handle(Request $request, Closure $next)
    {
        Preco::ocultarPara($request->user('sanctum'));
        try {
            return $next($request);
        } finally {
            Preco::mostrar();
        }
    }
}
