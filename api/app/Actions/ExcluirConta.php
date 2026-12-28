<?php

namespace App\Actions;

use App\Mail\ExclusaoConta;
use App\Models\Usuario;
use App\Models\UsuarioContaSocial;
use App\Services\LoginSocial\AppleTokens;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Exclusão da conta do Cliente: pelo próprio Cliente no app (#167; reaproveitada pelo site
 * na #154) e pelo admin no CMS (`DELETE /api/clientes/{id}`), com o mesmo efeito.
 *
 * Apaga os dados pessoais e de uso, anonimiza o registro em `usuarios` e faz o soft
 * delete (o que libera o e-mail: `email_ativo` vira NULL). Mantém pedidos e histórico
 * de status (prazo fiscal) sem os dados pessoais do Cliente, e os consentimentos (prova
 * exigida pela LGPD). A telemetria (recomendacao_eventos, brinde_eventos, brinde_resgates,
 * cupom_usos) segue ligada ao id, que deixa de identificar alguém.
 *
 * Quem entrou com a Apple tem o token revogado na Apple depois da transação (5.1.1(v)).
 *
 * Em transação e idempotente: repetir sobre uma conta já excluída não muda nada nem
 * reenvia o e-mail.
 */
class ExcluirConta
{
    /** Nome que fica no lugar do Cliente no registro anonimizado e nos pedidos mantidos. */
    const NOME_ANONIMO = 'Cliente excluído';

    public function __construct(private AppleTokens $appleTokens)
    {
    }

    public function executar(Usuario $cliente): void
    {
        $contato = DB::transaction(function () use ($cliente) {
            $usuario = Usuario::withTrashed()->lockForUpdate()->find($cliente->id);

            if (! $usuario || $usuario->trashed()) {
                return null;
            }

            // E-mail e nome originais, guardados antes de anonimizar para o aviso.
            $contato = ['email' => $usuario->email, 'nome' => $usuario->nome];
            // Lido antes de apagar a Conta social: a revogação na Apple roda fora da transação.
            $apple = UsuarioContaSocial::where('usuario_id', $usuario->id)->where('provedor', 'apple')->first();
            $contato['apple'] = $apple ? ['refresh_token' => $this->refreshTokenApple($apple)] : null;

            $this->apagarDados($usuario->id);
            $this->anonimizarPedidos($usuario->id);

            $usuario->forceFill([
                'nome' => self::NOME_ANONIMO,
                'email' => null,
                'senha' => Str::random(64),
                'telefone' => null,
                'telefone_normalizado' => null,
                'aprovacao_motivo' => null,
            ])->save();
            $usuario->delete();

            return $contato;
        });

        if ($contato && $contato['apple']) {
            $this->appleTokens->revogar($cliente->id, $contato['apple']['refresh_token']);
        }

        if ($contato && $contato['email']) {
            $this->avisar($cliente->id, $contato['email'], $contato['nome']);
        }
    }

    /** Token ilegível (ex.: APP_KEY trocada) não pode abortar a exclusão: segue sem revogar, com log. */
    private function refreshTokenApple(UsuarioContaSocial $conta): ?string
    {
        try {
            return $conta->refresh_token;
        } catch (DecryptException) {
            Log::warning('Apple: refresh token ilegível na exclusão de conta', ['usuario_id' => $conta->usuario_id]);

            return null;
        }
    }

    private function apagarDados(int $usuarioId): void
    {
        // usuario_dados, usuario_enderecos e usuario_tokens têm SoftDeletes: aqui o
        // delete é físico, senão o dado pessoal continuaria na linha.
        DB::table('usuario_dados')->where('usuario_id', $usuarioId)->delete();
        DB::table('usuario_enderecos')->where('usuario_id', $usuarioId)->delete();
        DB::table('usuario_tokens')->where('usuario_id', $usuarioId)->delete();
        DB::table('usuario_contas_sociais')->where('usuario_id', $usuarioId)->delete();
        DB::table('favoritos')->where('usuario_id', $usuarioId)->delete();
        DB::table('preferencias')->where('usuario_id', $usuarioId)->delete();
        DB::table('device_tokens')->where('usuario_id', $usuarioId)->delete();
        DB::table('segmento_usuario')->where('usuario_id', $usuarioId)->delete();

        $carrinhos = DB::table('carrinhos')->where('usuario_id', $usuarioId)->pluck('id');
        DB::table('carrinho_itens')->whereIn('carrinho_id', $carrinhos)->delete();
        DB::table('carrinhos')->whereIn('id', $carrinhos)->delete();

        // Todas as sessões: tokens Sanctum (app/CMS) e sessões web, se houver.
        DB::table('personal_access_tokens')
            ->where('tokenable_type', Usuario::class)
            ->where('tokenable_id', $usuarioId)
            ->delete();
        DB::table('sessions')->where('user_id', $usuarioId)->delete();
    }

    /**
     * Pedidos e usos de cupom ficam (prazo fiscal e métricas), mas sem o nome e o
     * telefone que o checkout copiou para a linha. As observações do pedido são texto
     * livre do Cliente (podem trazer endereço, telefone, nomes; o seed de dev também
     * as trata como dado pessoal), então saem junto.
     */
    private function anonimizarPedidos(int $usuarioId): void
    {
        DB::table('pedidos')
            ->where('usuario_id', $usuarioId)
            ->update(['nome' => self::NOME_ANONIMO, 'telefone' => null, 'observacoes' => null]);

        DB::table('cupom_usos')
            ->where('usuario_id', $usuarioId)
            ->update(['nome' => self::NOME_ANONIMO, 'telefone' => null]);
    }

    /**
     * Falha no envio não desfaz a exclusão: a conta já foi apagada. O log leva só a
     * classe da exceção: a mensagem do Mailer costuma citar o destinatário, e o e-mail
     * que acabamos de apagar não pode sobreviver no log.
     */
    private function avisar(int $usuarioId, string $email, string $nome): void
    {
        try {
            Mail::to($email)->send(new ExclusaoConta($nome));
        } catch (Throwable $e) {
            Log::error('Exclusão de conta: falha ao enviar o e-mail de confirmação', [
                'usuario_id' => $usuarioId,
                'erro' => get_class($e),
            ]);
        }
    }
}
