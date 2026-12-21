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
            $resposta = $next($request);
            // O app decide franja, preço e "Adicionar" por este header (1 = vê preço), sem endpoint próprio.
            $resposta->headers->set('X-Preco-Visivel', Preco::oculto() ? '0' : '1');

            return $resposta;
        } finally {
            Preco::mostrar();
        }
    }
}
