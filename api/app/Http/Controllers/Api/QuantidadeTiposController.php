<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QuantidadeTipo;

class QuantidadeTiposController extends Controller
{
    public function index()
    {
        $tipos = QuantidadeTipo::get();

        return response()->json($tipos);
    }
}
