<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Estado;

class EstadosController extends Controller
{
    public function index()
    {
        $estados = Estado::get();

        return response()->json($estados);
    }
}
