<?php

namespace App\Services\LoginSocial;

use App\Mail\ConfirmacaoLoginSocial;
use App\Models\Usuario;
use App\Models\UsuarioContaSocial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/**
 * Login social só casa Cliente existente (ADR 0004). Identidade com Conta social entra
 * direto; a primeira vez exige confirmar pelo e-mail do Cliente (anti-hijack), e a
 * resposta é a mesma exista ou não a conta (anti-enumeração, #160).
 */
class LoginSocial
{
    const NOMES = ['google' => 'Google'];

    const MENSAGEM_CONFIRMACAO = 'Se houver uma conta com este e-mail, enviamos um link para ativar o login com Google. Depois de confirmar, toque em "Continuar com Google" de novo.';

    /** Validade do link de confirmação, em minutos. */
    const VALIDADE_LINK = 60;

    /** Intervalo mínimo entre e-mails de confirmação para o mesmo Cliente, em segundos. */
    const INTERVALO_EMAIL = 300;

    public function __construct(private VerificadorIdToken $verificador)
    {
    }

    /**
     * Devolve o Cliente se a identidade já tem Conta social; senão dispara (quando
     * cabe) o e-mail de confirmação e devolve null.
     *
     * @throws IdTokenInvalido
     */
    public function autenticar(string $provedor, string $idToken): ?Usuario
    {
        $identidade = $this->verificador->verificar($provedor, $idToken);

        $conta = UsuarioContaSocial::where('provedor', $provedor)
            ->where('provedor_sub', $identidade['sub'])
            ->whereHas('Usuario', fn ($q) => $q->where('tipo_id', Usuario::TIPO_CLIENTE))
            ->first();

        if ($conta) {
            return $conta->Usuario;
        }

        $this->solicitarConfirmacao($provedor, $identidade);

        return null;
    }

    private function solicitarConfirmacao(string $provedor, array $identidade): void
    {
        $clientes = Usuario::where('tipo_id', Usuario::TIPO_CLIENTE)
            ->where('email_ativo', $identidade['email'])
            ->limit(2)
            ->get();

        if ($clientes->count() !== 1) {
            if ($clientes->count() > 1) {
                Log::warning('Login social: mais de um Cliente com o e-mail', [
                    'provedor' => $provedor,
                    'usuario_ids' => $clientes->pluck('id')->all(),
                ]);
            }

            return;
        }

        $cliente = $clientes->first();

        RateLimiter::attempt(
            "confirmacao-conta-social:{$cliente->id}",
            1,
            function () use ($cliente, $provedor, $identidade) {
                $url = URL::temporarySignedRoute('contas-sociais.show', now()->addMinutes(self::VALIDADE_LINK), [
                    'usuario' => $cliente->id,
                    'provedor' => $provedor,
                    'sub' => $identidade['sub'],
                    'email' => $identidade['email'],
                ]);

                Mail::to($cliente)->send(new ConfirmacaoLoginSocial($url, self::NOMES[$provedor], $identidade['email']));
            },
            self::INTERVALO_EMAIL,
        );
    }

    /**
     * Cria a Conta social confirmada pelo link do e-mail. Idempotente. Devolve false se a
     * identidade já pertence a outro Cliente ativo.
     */
    public function criarContaSocial(Usuario $cliente, string $provedor, string $sub, string $email, ?string $ip): bool
    {
        return DB::transaction(function () use ($cliente, $provedor, $sub, $email, $ip) {
            $existente = UsuarioContaSocial::with('Usuario')
                ->where('provedor', $provedor)
                ->where('provedor_sub', $sub)
                ->lockForUpdate()
                ->first();

            if ($existente && (int) $existente->usuario_id !== (int) $cliente->id) {
                if ($existente->Usuario) {
                    return false;
                }

                // Conta social de um Cliente excluído (soft delete): libera a identidade.
                $existente->delete();
            }

            UsuarioContaSocial::updateOrCreate(
                ['usuario_id' => $cliente->id, 'provedor' => $provedor],
                ['provedor_sub' => $sub, 'email_provedor' => $email],
            );

            Log::info('Login social: Conta social criada', [
                'usuario_id' => $cliente->id,
                'provedor' => $provedor,
                'ip' => $ip,
            ]);

            return true;
        });
    }
}
