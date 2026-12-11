<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;

class CompraController extends Controller
{
    public function index()
    {
        return view('site.compra');
    }
}
