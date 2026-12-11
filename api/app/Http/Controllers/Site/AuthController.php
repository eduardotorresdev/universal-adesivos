<?php

namespace App\Http\Controllers\Site;

use App\Actions\Feedback;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuthRecoverRequest;
use App\Http\Requests\AuthUpdateRequest;
use App\Http\Requests\Site\LoginRequest;
use App\Mail\EsqueciSenha;
use App\Models\Usuario;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class AuthController extends Controller
{
    const MENSAGEM_RECUPERACAO = 'Se houver uma conta com este e-mail, enviamos um link para redefinir a senha';

    public function index()
    {
        $previous = request()->input('voltar', session()->get('previous'));

        if ($previous) {
            session()->flash('previous', $previous);
        }

        return view('site.login');
    }

    public function login(LoginRequest $request)
    {
        $dados = $request->validated();

        if (Auth::attempt([
            'tipo_id' => 2,
            'email' => $dados['email'],
            'password' => $dados['senha'],
        ])) {
            $previous = session()->get('previous');

            if ($previous) {
                return redirect()->to($previous);
            }

            Feedback::create('Sessão iniciada com sucesso');

            return redirect()->route('area-do-cliente');
        } else {
            Feedback::create('E-mail ou senha inválidos', 'error');

            return redirect()->route('login')->withInput($request->except('senha'))->withErrors([
                'login' => 'E-mail ou senha inválidos',
            ]);
        }
    }

    public function logout()
    {
        Auth::logout();

        Feedback::create('Sessão encerrada com sucesso');

        return redirect()->route('home');
    }

    public function atualizacaoSenha()
    {
        $token = request()->input('token');

        $usuarioToken = UsuarioToken::whereHas('Usuario', function ($query) {
            return $query->where('tipo_id', 2);
        })
            ->where('token', $token)
            ->first();

        if (! $usuarioToken || ! $usuarioToken->is_valid) {
            Feedback::create('O link solicitado está expirado ou não existe, é necessário gerar um novo link', 'error');

            return redirect()->route('login');
        }

        $text = [
            'recuperar-conta' => [
                'title' => 'Altere a sua senha',
                'description' => 'Insira a sua nova senha para recuperar a sua conta',
                'action' => 'Alterar senha',
            ],
            'ativar-conta' => [
                'title' => 'Crie a sua senha',
                'description' => 'Insira uma senha para ativar e acessar a sua nova conta',
                'action' => 'Criar senha',
            ],
        ];

        $route = Route::getCurrentRoute()->getName();

        $data = $text[$route];
        $data['token'] = $token;

        return view('site.atualizacao-senha', $data);
    }

    public function atualizarSenha(AuthUpdateRequest $request)
    {
        $dados = $request->validated();

        $usuarioToken = UsuarioToken::whereHas('Usuario', function ($query) {
            return $query->where('tipo_id', 2);
        })
            ->where('token', $dados['token'])
            ->first();

        abort_if(! $usuarioToken, 404);

        $usuario = $usuarioToken->Usuario;
        $usuario->senha = $dados['senha'];
        $usuario->save();

        $usuarioToken->delete();

        Feedback::create('Senha atualizada com sucesso');

        return redirect()->route('login');
    }

    public function esqueciSenha()
    {
        return view('site.esqueci-senha');
    }

    public function recuperarConta(AuthRecoverRequest $request)
    {
        $dados = $request->validated();

        $usuario = Usuario::where('email', $dados['email'])
            ->where('tipo_id', 2)
            ->first();

        // Mesma resposta exista ou não a conta (#160).
        Feedback::create(self::MENSAGEM_RECUPERACAO);

        if (! $usuario) {
            return redirect()->route('login');
        }

        $usuarioToken = UsuarioToken::where('usuario_id', $usuario->id)
            ->orderBy('created_at', 'desc')
            ->first();

        if (! $usuarioToken || ! $usuarioToken->is_valid) {
            $usuarioToken = UsuarioToken::create([
                'status_id' => 1,
                'tipo' => 'recover',
                'token' => md5(Hash::make($dados['email'].date('hmYHis'))),
                'data_validade' => Carbon::now()->addHours(3),
                'usuario_id' => $usuario->id,
            ]);
        }

        Mail::to($usuario)->send(new EsqueciSenha($usuarioToken->token));

        return redirect()->route('login');
    }
}
