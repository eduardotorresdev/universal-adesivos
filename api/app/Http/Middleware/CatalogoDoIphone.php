<?php

namespace App\Http\Middleware;

use App\Support\CatalogoIos;
use Closure;
use Illuminate\Http\Request;

/** Liga, nas requests da API feitas pelo app do iPhone, o corte dos produtos `oculto_ios`. */
class CatalogoDoIphone
{
    public function handle(Request $request, Closure $next)
    {
        CatalogoIos::detectar($request->userAgent());
        try {
            $resposta = $next($request);
            $resposta->headers->set('Vary', 'User-Agent', false);

            return $resposta;
        } finally {
            CatalogoIos::limpar();
        }
    }
}
