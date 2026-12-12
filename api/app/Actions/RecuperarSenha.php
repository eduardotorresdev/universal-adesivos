<?php

namespace App\Actions;

use App\Mail\EsqueciSenha;
use App\Models\Usuario;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * "Esqueci a senha" (site, app e CMS): manda ao e-mail o link da página web onde se define
 * a nova senha (`/recuperar-conta?token=`, ou `/admin/recuperar-conta` no CMS). Quem chama
 * responde sempre `MENSAGEM`, exista ou não a conta (anti-enumeração, #160).
 */
class RecuperarSenha
{
    const MENSAGEM = 'Se houver uma conta com este e-mail, enviamos um link para redefinir a senha.';

    /** @param string $prefixo prefixo do link no e-mail: '' (site do Cliente) ou 'admin' (CMS) */
    public function executar(string $email, int $tipoId, string $prefixo = ''): void
    {
        $usuario = Usuario::where('email', $email)->where('tipo_id', $tipoId)->first();

        if (! $usuario) {
            return;
        }

        // Reaproveita o token ainda válido: pedir de novo não invalida o link anterior.
        $usuarioToken = UsuarioToken::where('usuario_id', $usuario->id)
            ->orderBy('created_at', 'desc')
            ->first();

        if (! $usuarioToken || ! $usuarioToken->is_valid) {
            $usuarioToken = UsuarioToken::create([
                'status_id' => 1,
                'tipo' => 'recover',
                'token' => md5(Hash::make($email.date('hmYHis'))),
                'data_validade' => Carbon::now()->addHours(3),
                'usuario_id' => $usuario->id,
            ]);
        }

        Mail::to($usuario)->send(new EsqueciSenha($usuarioToken->token, $prefixo));
    }
}
