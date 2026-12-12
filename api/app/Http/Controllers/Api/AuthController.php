<?php

namespace App\Http\Controllers\Api;

use App\Actions\RecuperarSenha;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuthRecoverRequest;
use App\Http\Requests\AuthUpdateRequest;
use App\Http\Requests\Cms\AuthRequest;
use App\Models\Usuario;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    const ACCESS_TOKEN_TTL = 2; // horas

    const REFRESH_TOKEN_TTL = 168; // horas - 168 = 1 SEMANA

    const MENSAGEM_RECUPERACAO = RecuperarSenha::MENSAGEM;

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

    public function recuperarSenha(AuthRecoverRequest $request, RecuperarSenha $recuperarSenha)
    {
        $recuperarSenha->executar($request->validated()['email'], Usuario::TIPO_ADMIN, 'admin');

        // Mesma resposta exista ou não a conta (#160).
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
