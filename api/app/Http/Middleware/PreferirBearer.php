<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Com `Authorization: Bearer`, o Sanctum autentica só pelo token. Sem isso, ele olha primeiro a sessão
 * (`sanctum.guard`) e, no mesmo navegador, o cliente logado no site "vencia" o admin do CMS: 403 em
 * todas as APIs do CMS (bug de prod, 14/12). Sem Bearer nada muda: o checkout do site segue pela sessão.
 */
class PreferirBearer
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->bearerToken()) {
            config(['sanctum.guard' => []]);
        }

        return $next($request);
    }
}
