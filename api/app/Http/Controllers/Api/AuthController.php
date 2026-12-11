<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthRecoverRequest;
use App\Http\Requests\AuthUpdateRequest;
use App\Http\Requests\Cms\AuthRequest;
use App\Mail\EsqueciSenha;
use App\Models\Usuario;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    const ACCESS_TOKEN_TTL = 2; // horas

    const REFRESH_TOKEN_TTL = 168; // horas - 168 = 1 SEMANA

    const MENSAGEM_RECUPERACAO = 'Se houver uma conta com este e-mail, enviamos um link para redefinir a senha';

    public function login(AuthRequest $request)
    {
        try {
            $dados = $request->validated();

            $usuario = Usuario::where('email', $dados['email'])
                ->where('tipo_id', 1)
                ->first();

            if (! $usuario || ! Hash::check($dados['senha'], $usuario->senha)) {
                throw ValidationException::withMessages([
                    'email' => ['E-mail ou senha inválidos'],
                ]);
            }

            $permissions = [];
            $usuario->getAllPermissions()->each(function ($permission) use (&$permissions) {
                $permissions[$permission->name] = $permission->label." $permission->title";
            });

            return response()->json([
                'user' => [
                    'id' => $usuario->id,
                    'name' => $usuario->nome,
                    'email' => $usuario->email,
                ],
                'token' => $usuario
                    ->createToken('access', ['*'], Carbon::now()->addHours(self::ACCESS_TOKEN_TTL))
                    ->plainTextToken,
                'refresh_token' => $dados['lembrar_senha'] ? $usuario
                    ->createToken('refresh', ['*'], Carbon::now()->addHours(self::REFRESH_TOKEN_TTL))
                    ->plainTextToken : null,
                'permissions' => $permissions,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function logout(Request $request)
    {
        try {
            $usuario = $request->user();
            $usuario->tokens()->delete();
            Auth::logout($usuario);

            return response()->json([
                'message' => 'Sessão encerrada com sucesso',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function refresh(Request $request)
    {
        try {
            $usuario = $request->user();
            $refreshToken = $usuario->currentAccessToken();

            if ($refreshToken->name !== 'refresh') {
                throw new Exception('Atualização de sessão inválida');
            }

            $usuario->tokens()->each(function ($token) {
                if ($token->name === 'access') {
                    $token->delete();
                }
            });

            return response()->json([
                'token' => $usuario
                    ->createToken('access', ['*'], Carbon::now()->addHours(self::ACCESS_TOKEN_TTL))
                    ->plainTextToken,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function recuperarSenha(AuthRecoverRequest $request)
    {
        $dados = $request->validated();

        $usuario = Usuario::where('email', $dados['email'])
            ->where('tipo_id', 1)
            ->first();

        // Mesma resposta exista ou não a conta (#160).
        if (! $usuario) {
            return response()->json(['message' => self::MENSAGEM_RECUPERACAO]);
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

        Mail::to($usuario)->send(new EsqueciSenha($usuarioToken->token, 'admin'));

        return response()->json(['message' => self::MENSAGEM_RECUPERACAO]);
    }

    public function atualizarSenha(AuthUpdateRequest $request)
    {
        $dados = $request->validated();

        $usuarioToken = UsuarioToken::whereHas('Usuario', function ($query) {
            return $query->where('tipo_id', 1);
        })
            ->where('token', $dados['token'])
            ->first();

        if (! $usuarioToken) {
            return response()->json(['message' => 'O link solicitado está expirado ou não existe'], 400);
        }

        $usuario = $usuarioToken->Usuario;
        $usuario->senha = $dados['senha'];
        $usuario->save();

        return response()->json(['message' => 'Senha atualizada com sucesso! Você já pode efetuar o login']);
    }
}
