<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\LoginSocial\LoginSocial;
use Illuminate\Http\Request;

/**
 * Confirmação do 1º login social pelo link assinado do e-mail (ADR 0004). O GET só
 * mostra a pergunta — scanners de e-mail abrem links, mas não enviam o formulário —
 * e a Conta social nasce no POST.
 */
class ContasSociaisController extends Controller
{
    public function show(Request $request)
    {
        $dados = $this->dados($request);

        if (! $dados) {
            return $this->resultado(false, 'Este link não é mais válido. Tente entrar pelo app de novo.');
        }

        return view('site.conta-social', [
            'estado' => 'confirmar',
            'provedor' => LoginSocial::NOMES[$dados['provedor']],
            'email' => $dados['email'],
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, LoginSocial $loginSocial)
    {
        $dados = $this->dados($request);

        if (! $dados) {
            return $this->resultado(false, 'Este link não é mais válido. Tente entrar pelo app de novo.');
        }

        $nome = LoginSocial::NOMES[$dados['provedor']];

        if (! $loginSocial->criarContaSocial($dados['cliente'], $dados['provedor'], $dados['sub'], $dados['email'], $request->ip())) {
            return $this->resultado(false, "Esta conta {$nome} já está ligada a outro cadastro. Fale com a gente pelo atendimento.");
        }

        $com = LoginSocial::COM[$dados['provedor']];

        return $this->resultado(true, "Pronto! Volte ao app e toque em \"Continuar {$com}\" para entrar.");
    }

    private function dados(Request $request): ?array
    {
        // Assinatura checada aqui (e não no middleware `signed`) para o link
        // expirado cair na página explicando o que fazer, e não num 403 cru.
        if (! $request->hasValidSignature()) {
            return null;
        }

        $provedor = (string) $request->query('provedor');

        if (! isset(LoginSocial::NOMES[$provedor]) || ! $request->query('sub') || ! $request->query('email')) {
            return null;
        }

        $cliente = Usuario::where('tipo_id', Usuario::TIPO_CLIENTE)->find($request->query('usuario'));

        if (! $cliente) {
            return null;
        }

        return [
            'cliente' => $cliente,
            'provedor' => $provedor,
            'sub' => (string) $request->query('sub'),
            'email' => (string) $request->query('email'),
        ];
    }

    private function resultado(bool $sucesso, string $mensagem)
    {
        return response()->view('site.conta-social', [
            'estado' => $sucesso ? 'sucesso' : 'erro',
            'mensagem' => $mensagem,
        ], $sucesso ? 200 : 422);
    }
}
