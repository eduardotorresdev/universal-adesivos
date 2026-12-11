<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;

class InstitucionalController extends Controller
{
    public function privacidade()
    {
        return view('site.institucional.privacidade', ['empresa' => config('empresa')]);
    }

    public function termos()
    {
        return view('site.institucional.termos', ['empresa' => config('empresa')]);
    }

    /**
     * Página pública exigida pela Google Play (Data safety → exclusão de conta): como
     * pedir a exclusão pelo app ou pelo site e o que acontece com os dados (#154).
     */
    public function exclusaoConta()
    {
        return view('site.institucional.exclusao-de-conta', ['empresa' => config('empresa')]);
    }
}
