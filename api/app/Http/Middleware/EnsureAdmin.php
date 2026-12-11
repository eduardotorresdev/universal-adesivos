<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user() && (int) $request->user()->tipo_id === \App\Models\Usuario::TIPO_ADMIN, 403);

        return $next($request);
    }
}
