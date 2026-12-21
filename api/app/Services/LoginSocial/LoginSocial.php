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
    const NOMES = ['google' => 'Google', 'apple' => 'Apple'];

    /** Como o provedor aparece no botão e nas mensagens ("Continuar com a Apple", guia da Apple em pt-BR). */
    const COM = ['google' => 'com Google', 'apple' => 'com a Apple'];

    /** E-mail de relay do "Ocultar meu e-mail" da Apple: nunca casa com o e-mail do cadastro (ADR 0004). */
    const DOMINIO_RELAY_APPLE = '@privaterelay.appleid.com';

    const MENSAGEM_RELAY_APPLE = 'Não conseguimos achar sua conta porque o e-mail foi ocultado na Apple. Em Ajustes > [seu nome] > Iniciar Sessão com a Apple, remova a Universal Adesivos e entre de novo escolhendo "Compartilhar meu e-mail" (o mesmo do seu cadastro).';

    /** Validade do link de confirmação, em minutos. */
    const VALIDADE_LINK = 60;

    /** Intervalo mínimo entre e-mails de confirmação para o mesmo Cliente, em segundos. */
    const INTERVALO_EMAIL = 300;

    public function __construct(private VerificadorIdToken $verificador)
    {
    }

    public static function mensagemConfirmacao(string $provedor): string
    {
        $com = self::COM[$provedor];

        return "Se houver uma conta com este e-mail, enviamos um link para ativar o login {$com}. Depois de confirmar, toque em \"Continuar {$com}\" de novo.";
    }

    /**
     * Devolve o Cliente se a identidade já tem Conta social; senão dispara (quando
     * cabe) o e-mail de confirmação e devolve a mensagem do 1º uso.
     *
     * @throws IdTokenInvalido
     */
    public function autenticar(string $provedor, string $idToken): Usuario|string|CadastroNecessario
    {
        $identidade = $this->verificador->verificar($provedor, $idToken);

        $conta = UsuarioContaSocial::where('provedor', $provedor)
            ->where('provedor_sub', $identidade['sub'])
            ->whereHas('Usuario', fn ($q) => $q->where('tipo_id', Usuario::TIPO_CLIENTE))
            ->first();

        if ($conta) {
            return $conta->Usuario;
        }

        // O relay não casa com ninguém, então dizer isso não revela se há conta (#160).
        if (str_ends_with($identidade['email'], self::DOMINIO_RELAY_APPLE)) {
            return self::MENSAGEM_RELAY_APPLE;
        }

        if ($identidade['email'] === '') {
            return self::mensagemConfirmacao($provedor);
        }

        // Cadastro com aprovação (revisão do ADR 0004): e-mail sem Cliente vai para o cadastro da loja. Revelar
        // isso não abre vazamento novo: o POST /api/cadastros já diz "Já existe uma conta com este e-mail".
        if (! Usuario::where('tipo_id', Usuario::TIPO_CLIENTE)->where('email_ativo', $identidade['email'])->exists()) {
            return new CadastroNecessario($identidade['email'], $identidade['nome'] ?? '');
        }

        $this->solicitarConfirmacao($provedor, $identidade);

        return self::mensagemConfirmacao($provedor);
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
