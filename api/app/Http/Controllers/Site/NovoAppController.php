<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\NovoApp;

/**
 * Landing de autoinscrição de testadores do novo app. O form posta em
 * POST /api/testadores; os passos (grupo → opt-in → loja) já vêm renderizados
 * e ficam ocultos até a inscrição dar certo.
 */
class NovoAppController extends Controller
{
    public function index()
    {
        return view('site.novo-app', [
            'passos' => NovoApp::passos('android'),
            'passosIos' => NovoApp::iosDisponivel() ? NovoApp::passos('ios') : [],
            'iosDisponivel' => NovoApp::iosDisponivel(),
        ]);
    }
}
