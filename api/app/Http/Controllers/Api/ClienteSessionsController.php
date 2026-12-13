<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClienteSessionRequest;
use App\Models\Usuario;
use App\Services\LoginSocial\AppleTokens;
use App\Services\LoginSocial\IdTokenInvalido;
use App\Services\LoginSocial\LoginSocial;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClienteSessionsController extends Controller
{
    const ACCESS_TOKEN_TTL = 2; // horas

    const REFRESH_TOKEN_TTL = 8760; // horas - 1 ano deslizante: cliente fica logado até sair

    public function store(ClienteSessionRequest $request, LoginSocial $loginSocial, AppleTokens $appleTokens)
    {
        if ($request->isSocial()) {
            return $this->storeSocial($request, $loginSocial, $appleTokens);
        }

        try {
            $dados = $request->validated();

            $usuario = Usuario::with(['Dados', 'Endereco.Cidade.Estado'])
                ->where('email', $dados['email'])
                ->where('tipo_id', 2)
                ->first();

            if (! $usuario || ! Hash::check($dados['senha'], $usuario->senha)) {
                throw ValidationException::withMessages([
                    'email' => ['E-mail ou senha inválidos'],
                ]);
            }

            return response()->json($this->sessao($usuario));
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Login social (ADR 0004/0005). Identidade com Conta social → sessão (200). Primeira vez
     * → 202 com a mesma mensagem exista ou não o Cliente; a Conta social nasce quando ele
     * confirma pelo link enviado ao e-mail do cadastro.
     */
    private function storeSocial(ClienteSessionRequest $request, LoginSocial $loginSocial, AppleTokens $appleTokens)
    {
        $dados = $request->validated();

        try {
            $usuario = $loginSocial->autenticar($dados['provedor'], $dados['id_token']);
        } catch (IdTokenInvalido $e) {
            Log::info('Login social: ID token rejeitado', ['provedor' => $dados['provedor'], 'motivo' => $e->getMessage()]);

            return response()->json([
                'message' => 'Não foi possível entrar '.($dados['provedor'] === 'apple' ? 'com a Apple' : 'com o Google').'. Tente novamente.',
            ], 400);
        }

        if (is_string($usuario)) {
            return response()->json([
                'message' => $usuario,
                'confirmacao_pendente' => true,
            ], 202);
        }

        if ($dados['provedor'] === 'apple' && ! empty($dados['authorization_code'])) {
            $appleTokens->guardarRefreshToken($usuario, $dados['authorization_code']);
        }

        $usuario->load(['Dados', 'Endereco.Cidade.Estado']);

        return response()->json($this->sessao($usuario));
    }

    private function sessao(Usuario $usuario): array
    {
        // Cada login (aparelho) marca seu par access/refresh, para logout/refresh não tocarem nos outros (#10).
        $sessao = 'sessao:'.Str::uuid();

        return [
            'user' => $this->serializeUsuario($usuario),
            'token' => $usuario
                ->createToken('access', ['*', $sessao], Carbon::now()->addHours(self::ACCESS_TOKEN_TTL))
                ->plainTextToken,
            'refresh_token' => $usuario
                ->createToken('refresh', ['*', $sessao], Carbon::now()->addHours(self::REFRESH_TOKEN_TTL))
                ->plainTextToken,
        ];
    }

    private function sessaoDoToken($token): ?string
    {
        return collect(is_array($token->abilities) ? $token->abilities : [])->first(fn ($ability) => str_starts_with($ability, 'sessao:'));
    }

    private function tokensDaSessao(Usuario $usuario, string $sessao)
    {
        // shortcut: filtra em PHP (abilities é texto JSON; poucos tokens por cliente), trocar por query se crescer.
        return $usuario->tokens()->get()->filter(fn ($token) => in_array($sessao, $token->abilities ?? [], true));
    }

    public function refresh(Request $request)
    {
        try {
            $usuario = $request->user();
            $refreshToken = $usuario?->currentAccessToken();

            if (! $usuario || ! $refreshToken || $refreshToken->name !== 'refresh') {
                throw new Exception('Atualização de sessão inválida');
            }

            // Refresh de antes do #10 (sem marca): passa a ter sessão própria a partir daqui.
            $sessao = $this->sessaoDoToken($refreshToken) ?? 'sessao:'.Str::uuid();

            // Janela deslizante: quem abre o app dentro de 1 ano não precisa logar de novo.
            $refreshToken->forceFill([
                'abilities' => ['*', $sessao],
                'expires_at' => Carbon::now()->addHours(self::REFRESH_TOKEN_TTL),
            ])->save();

            // Só o access deste aparelho; os dos outros seguem valendo.
            $this->tokensDaSessao($usuario, $sessao)
                ->where('name', 'access')
                ->each->delete();

            return response()->json([
                'token' => $usuario
                    ->createToken('access', ['*', $sessao], Carbon::now()->addHours(self::ACCESS_TOKEN_TTL))
                    ->plainTextToken,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function destroy(Request $request)
    {
        try {
            $usuario = $request->user();
            $token = $usuario?->currentAccessToken();

            // Encerra só a sessão deste aparelho (#10); token sem marca (pré-#10) cai sozinho.
            if ($token && $sessao = $this->sessaoDoToken($token)) {
                $this->tokensDaSessao($usuario, $sessao)->each->delete();
            }

            $token?->delete();

            return response()->json([
                'message' => 'Sessão encerrada com sucesso',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    private function serializeUsuario(Usuario $usuario): array
    {
        return [
            'id' => $usuario->id,
            'nome' => $usuario->nome,
            'nome_curto' => $usuario->nome_curto,
            'email' => $usuario->email,
            'dados' => $usuario->Dados,
            'endereco' => $usuario->Endereco ? [
                ...$usuario->Endereco->toArray(),
                'cidade' => $usuario->Endereco->Cidade ? [
                    ...$usuario->Endereco->Cidade->toArray(),
                    'estado' => $usuario->Endereco->Cidade->Estado,
                ] : null,
            ] : null,
        ];
    }
}
