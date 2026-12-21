<?php

namespace App\Actions;

use App\Mail\AvisoCadastro;
use App\Models\Usuario;
use App\Models\UsuarioDado;
use App\Rules\CpfCnpj;
use App\Support\Documento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Autocadastro do lojista (cadastro com aprovação antes do preço), o mesmo para o app (`POST /api/cadastros`)
 * e o site (`POST /cadastro`): valida, cria o cliente pendente e avisa o lojista e a equipe.
 */
class CriarCadastro
{
    public function executar(Request $request): Usuario
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $dados = $request->validate([
            'nome_loja' => 'required|string|max:120',
            'cpf_cnpj' => ['required', 'string', new CpfCnpj()],
            'nome' => 'required|string|max:255',
            'whatsapp' => ['required', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
            'cidade_id' => 'required|integer|exists:cidades,id',
            // email_ativo (#159): conta excluída libera o e-mail.
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email_ativo')->where('tipo_id', Usuario::TIPO_CLIENTE)],
            'senha' => 'required|string|min:6|max:255',
        ], ['whatsapp.regex' => 'WhatsApp inválido.', 'email.unique' => 'Já existe uma conta com este e-mail.']);

        $usuario = DB::transaction(function () use ($dados) {
            $usuario = Usuario::create([
                'tipo_id' => Usuario::TIPO_CLIENTE,
                'status_id' => 1,
                'aprovacao' => Usuario::APROVACAO_PENDENTE,
                'nome' => $dados['nome'],
                'email' => $dados['email'],
                'senha' => $dados['senha'],
                'telefone' => $dados['whatsapp'],
            ]);
            UsuarioDado::create([
                'tipo_pessoa' => strlen(preg_replace('/\D+/', '', $dados['cpf_cnpj'])) === 14 ? 2 : 1,
                'nome_loja' => $dados['nome_loja'],
                'cpf_cnpj' => Documento::formatar($dados['cpf_cnpj']),
                'contato' => $dados['nome'],
                'whatsapp' => $dados['whatsapp'],
                'cidade_id' => $dados['cidade_id'],
                'usuario_id' => $usuario->id,
            ]);

            return $usuario->fresh(['Dados.Cidade.Estado', 'Endereco']);
        });

        // Avisos são efeito colateral: o cadastro já existe; SMTP fora do ar não pode virar erro (o lojista recadastraria).
        foreach ([
            fn () => Mail::to($usuario)->send(new AvisoCadastro('recebido', $usuario)),
            fn () => Mail::bcc(Usuario::where('tipo_id', Usuario::TIPO_ADMIN)->get())->send(new AvisoCadastro('novo', $usuario)),
        ] as $aviso) {
            try {
                $aviso();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $usuario;
    }
}
