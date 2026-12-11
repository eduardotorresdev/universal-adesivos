<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Status;

class StatusController extends Controller
{
    public function index()
    {
        $usuarios = Status::where('id', '>', 2)->get();

        return response()->json($usuarios);
    }
}
