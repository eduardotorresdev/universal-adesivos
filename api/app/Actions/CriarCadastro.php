<?php

namespace App\Actions;

use App\Mail\AvisoCadastro;
use App\Models\Usuario;
use App\Models\UsuarioContaSocial;
use App\Models\UsuarioDado;
use App\Rules\CpfCnpj;
use App\Services\LoginSocial\AppleTokens;
use App\Services\LoginSocial\IdTokenInvalido;
use App\Services\LoginSocial\LoginSocial;
use App\Services\LoginSocial\VerificadorIdToken;
use App\Support\Documento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Autocadastro do lojista (cadastro com aprovação antes do preço), o mesmo para o app (`POST /api/cadastros`)
 * e o site (`POST /cadastro`): valida, cria o cliente pendente e avisa o lojista e a equipe.
 */
class CriarCadastro
{
    public function __construct(private VerificadorIdToken $verificador, private AppleTokens $appleTokens)
    {
    }

    public function executar(Request $request): Usuario
    {
        // Pelo login social (app): o id_token substitui a senha e o e-mail vem dele, verificado no provedor.
        $identidade = $request->filled('id_token') ? $this->identidade($request) : null;
        $request->merge(['email' => $identidade['email'] ?? mb_strtolower(trim((string) $request->input('email')))]);
        $dados = $request->validate([
            'nome_loja' => 'required|string|max:120',
            'cpf_cnpj' => ['required', 'string', new CpfCnpj()],
            'nome' => 'required|string|max:255',
            'whatsapp' => ['required', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
            'cidade_id' => 'required|integer|exists:cidades,id',
            // email_ativo (#159): conta excluída libera o e-mail.
            'email' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'email_ativo')->where('tipo_id', Usuario::TIPO_CLIENTE)],
            'senha' => [$identidade ? 'nullable' : 'required', 'string', 'min:6', 'max:255'],
        ], ['whatsapp.regex' => 'WhatsApp inválido.', 'email.unique' => 'Já existe uma conta com este e-mail.']);

        $usuario = DB::transaction(function () use ($dados, $identidade) {
            $usuario = Usuario::create([
                'tipo_id' => Usuario::TIPO_CLIENTE,
                'status_id' => 1,
                'aprovacao' => Usuario::APROVACAO_PENDENTE,
                'nome' => $dados['nome'],
                'email' => $dados['email'],
                'senha' => $dados['senha'] ?? null,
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
            if ($identidade) {
                // Conta social de um Cliente excluído (soft delete) libera a identidade, como em LoginSocial::criarContaSocial.
                UsuarioContaSocial::where('provedor', $identidade['provedor'])->where('provedor_sub', $identidade['sub'])->delete();
                UsuarioContaSocial::create([
                    'usuario_id' => $usuario->id, 'provedor' => $identidade['provedor'],
                    'provedor_sub' => $identidade['sub'], 'email_provedor' => $identidade['email'],
                ]);
            }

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

        if ($identidade && $identidade['provedor'] === 'apple' && $request->filled('authorization_code')) {
            $this->appleTokens->guardarRefreshToken($usuario, (string) $request->input('authorization_code'));
        }

        return $usuario;
    }

    /** @return array{provedor: string, sub: string, email: string} */
    private function identidade(Request $request): array
    {
        $request->validate([
            'provedor' => 'required|string|in:google,apple',
            'id_token' => 'required|string|max:4096',
            'authorization_code' => 'nullable|string|max:1024',
        ]);
        $provedor = (string) $request->input('provedor');
        $erro = fn (string $m) => ValidationException::withMessages(['id_token' => $m]);

        try {
            $identidade = $this->verificador->verificar($provedor, (string) $request->input('id_token'));
        } catch (IdTokenInvalido) {
            throw $erro('Não foi possível confirmar sua conta '.LoginSocial::NOMES[$provedor].'. Entre de novo com '.LoginSocial::NOMES[$provedor].'.');
        }
        if ($identidade['email'] === '') {
            throw $erro('A conta '.LoginSocial::NOMES[$provedor].' não informou o e-mail. Cadastre-se com e-mail e senha.');
        }
        // Apple com e-mail oculto (relay) não cadastra, como no login (ADR 0004): evita um 2º Cliente para quem já tem conta.
        if (str_ends_with($identidade['email'], LoginSocial::DOMINIO_RELAY_APPLE)) {
            throw $erro(LoginSocial::MENSAGEM_RELAY_APPLE);
        }
        // Identidade já ligada a um Cliente: é login, não cadastro (e não pode ser tomada).
        if (UsuarioContaSocial::where('provedor', $provedor)->where('provedor_sub', $identidade['sub'])->whereHas('Usuario')->exists()) {
            throw $erro('Esta conta '.LoginSocial::NOMES[$provedor].' já tem cadastro. Entre com ela.');
        }

        return ['provedor' => $provedor, 'sub' => $identidade['sub'], 'email' => $identidade['email']];
    }
}
