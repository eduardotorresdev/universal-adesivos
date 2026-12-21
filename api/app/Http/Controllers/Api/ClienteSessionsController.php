<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClienteSessionRequest;
use App\Models\Usuario;
use App\Services\LoginSocial\AppleTokens;
use App\Services\LoginSocial\CadastroNecessario;
use App\Services\LoginSocial\IdTokenInvalido;
use App\Services\LoginSocial\LoginSocial;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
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
     * Login social (ADR 0004/0005). Identidade com Conta social → sessão (200). Primeira vez de
     * um Cliente existente → 202 `confirmacao_pendente`; a Conta social nasce quando ele confirma
     * pelo link enviado ao e-mail do cadastro. E-mail sem Cliente → 202 `cadastro_necessario`.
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

        if ($usuario instanceof CadastroNecessario) {
            // O app abre o cadastro e reenvia o mesmo id_token no POST /api/cadastros, no lugar da senha.
            return response()->json([
                'message' => CadastroNecessario::MENSAGEM,
                'code' => 'cadastro_necessario',
                // App antigo (sem `code`) cai no ramo de mensagem; sem esta chave ele gravaria uma sessão vazia.
                'confirmacao_pendente' => true,
                'email' => $usuario->email,
                'nome' => $usuario->nome,
            ], 202);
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

    /** Também abre a sessão do autocadastro (CadastrosController). */
    public function sessao(Usuario $usuario): array
    {
        $sessao = Usuario::novaSessao();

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

    public function refresh(Request $request)
    {
        try {
            $usuario = $request->user();
            $refreshToken = $usuario?->currentAccessToken();

            if (! $usuario || ! $refreshToken || $refreshToken->name !== 'refresh') {
                throw new Exception('Atualização de sessão inválida');
            }

            // Janela deslizante: quem abre o app dentro de 1 ano não precisa logar de novo.
            $refreshToken->forceFill(['expires_at' => Carbon::now()->addHours(self::REFRESH_TOKEN_TTL)])->save();

            return response()->json([
                'token' => $usuario->renovarAcesso($refreshToken, self::ACCESS_TOKEN_TTL),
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
            $usuario?->encerrarSessao($usuario->currentAccessToken());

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
            'aprovacao' => $usuario->aprovacao,
            // Cadastro pelo login social não tem senha: o app troca "Alterar senha" por "Criar senha" (recuperação).
            'tem_senha' => $usuario->getAuthPassword() !== null,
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
