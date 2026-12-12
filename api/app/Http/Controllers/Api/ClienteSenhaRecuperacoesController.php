<?php

namespace App\Http\Controllers\Api;

use App\Actions\RecuperarSenha;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuthRecoverRequest;
use App\Models\Usuario;

/** "Esqueci a senha" do app: o link do e-mail abre a página web do site (`/recuperar-conta`). */
class ClienteSenhaRecuperacoesController extends Controller
{
    public function store(AuthRecoverRequest $request, RecuperarSenha $recuperarSenha)
    {
        $recuperarSenha->executar($request->validated()['email'], Usuario::TIPO_CLIENTE);

        // Mesma resposta exista ou não a conta (#160).
        return response()->json(['message' => RecuperarSenha::MENSAGEM]);
    }
}
