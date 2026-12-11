<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cidade;

class CidadesController extends Controller
{
    public function porEstado($estado_id)
    {
        $cidades = Cidade::where('estado_id', $estado_id)->get();

        return response()->json($cidades);
    }
}
