<?php

namespace App\Http\Controllers\Site;

use App\Actions\CriarCadastro;
use App\Http\Controllers\Controller;
use App\Models\Estado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Cadastro do lojista no site (cadastro com aprovação antes do preço). Mesma regra do app: `App\Actions\CriarCadastro`. */
class CadastrosController extends Controller
{
    public function create()
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        return view('site.cadastro', ['estados' => Estado::orderBy('nome')->get()]);
    }

    public function store(Request $request, CriarCadastro $criar)
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        $usuario = $criar->executar($request);
        Auth::login($usuario);
        $request->session()->regenerate();

        return redirect()->route('cadastro.enviado');
    }

    /** Sem estado "em análise": confirma o prazo e devolve ao catálogo, que o pendente vê como visitante. */
    public function enviado()
    {
        return view('site.cadastro-enviado', ['usuario' => Auth::user()]);
    }
}
