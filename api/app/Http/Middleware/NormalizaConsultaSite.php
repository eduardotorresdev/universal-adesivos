<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Parâmetros escalares do site (`?marca[]=x`) chegam como array e davam 500 nas views: descarta o que não é texto. */
class NormalizaConsultaSite
{
    public function handle(Request $request, Closure $next)
    {
        $query = $request->query->all();
        foreach (['marca', 'modelo', 'busca', 'ordenar-por'] as $chave) {
            if (isset($query[$chave]) && ! is_string($query[$chave])) {
                $request->query->remove($chave);
            }
        }
        // Filtros planos (cilindrada[]=x): só lista de textos.
        foreach (['cilindrada', 'ano', 'acabamento', 'tema'] as $grupo) {
            if (isset($query[$grupo])) {
                $request->query->set($grupo, array_values(array_filter((array) $query[$grupo], 'is_string')));
            }
        }

        return $next($request);
    }
}
