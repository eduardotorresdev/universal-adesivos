<?php

namespace App\Http\Middleware;

use App\Support\Preco;
use Closure;
use Illuminate\Http\Request;

/** Carrinho e pedido: com a trava ligada, só quem vê preço (cliente aprovado ou admin). */
class EnsureAprovado
{
    public function handle(Request $request, Closure $next)
    {
        $usuario = $request->user('sanctum');
        if (! Preco::vePreco($usuario)) {
            return response()->json([
                'message' => $usuario ? 'Seu cadastro ainda não foi aprovado.' : 'Entre com um cadastro aprovado para comprar.',
                'code' => $usuario ? 'aprovacao_pendente' : 'cadastro_necessario',
            ], $usuario ? 403 : 401);
        }

        return $next($request);
    }
}
