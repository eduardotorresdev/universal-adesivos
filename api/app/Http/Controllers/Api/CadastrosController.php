<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\AvisoCadastro;
use App\Models\DeviceToken;
use App\Models\Usuario;
use App\Models\UsuarioDado;
use App\Rules\CpfCnpj;
use App\Services\Campanha\ExpoPush;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Cadastro com aprovação antes do preço: o lojista se cadastra (nasce pendente e já sai logado, vendo como
 * visitante), a equipe aprova ou recusa no painel. Ver `App\Support\Preco` e docs/deploy-prod.md.
 */
class CadastrosController extends Controller
{
    /** POST /api/cadastros (público): cria o cliente pendente e devolve a sessão, como o login. */
    public function store(Request $request, ClienteSessionsController $sessoes): JsonResponse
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
        $this->avisar(fn () => Mail::to($usuario)->send(new AvisoCadastro('recebido', $usuario)));
        $this->avisar(fn () => Mail::bcc(Usuario::where('tipo_id', Usuario::TIPO_ADMIN)->get())->send(new AvisoCadastro('novo', $usuario)));

        return response()->json($sessoes->sessao($usuario), 201);
    }

    /** GET /api/cadastros?aprovacao=pendente|recusado (painel): a fila, mais antigos primeiro, e o total pendente (contador do menu). */
    public function index(Request $request): JsonResponse
    {
        $aprovacao = $request->validate(['aprovacao' => 'nullable|in:pendente,recusado'])['aprovacao'] ?? Usuario::APROVACAO_PENDENTE;
        $pendentes = Usuario::where('tipo_id', Usuario::TIPO_CLIENTE)->where('aprovacao', Usuario::APROVACAO_PENDENTE)->count();
        // ?contagem=1: só o contador (menu e Página Inicial, em toda página do painel), sem baixar a fila.
        if ($request->boolean('contagem')) {
            return response()->json(['data' => [], 'meta' => ['pendentes' => $pendentes]]);
        }
        $clientes = Usuario::query()->with('Dados.Cidade.Estado')
            ->where('tipo_id', Usuario::TIPO_CLIENTE)->where('aprovacao', $aprovacao)
            ->orderBy($aprovacao === Usuario::APROVACAO_PENDENTE ? 'created_at' : 'updated_at', $aprovacao === Usuario::APROVACAO_PENDENTE ? 'asc' : 'desc')
            ->get();

        return response()->json([
            'data' => $clientes->map(fn (Usuario $u) => [
                'id' => $u->id,
                'loja' => $u->Dados?->nome_loja,
                'nome' => $u->nome,
                'email' => $u->email,
                'documento' => Documento::formatar($u->Dados?->cpf_cnpj),
                'cidade' => $u->Dados?->Cidade ? $u->Dados->Cidade->nome.'/'.$u->Dados->Cidade->Estado?->uf : null,
                'whatsapp' => $u->Dados?->whatsapp,
                'whatsapp_link' => ($d = preg_replace('/\D+/', '', (string) $u->Dados?->whatsapp)) ? 'https://wa.me/55'.$d : null,
                'motivo' => $u->aprovacao_motivo,
                'created_at' => $u->created_at,
            ])->values(),
            'meta' => ['pendentes' => $pendentes],
        ]);
    }

    /** POST /api/clientes/{id}/aprovacoes (painel): aprova (também um recusado), avisa por e-mail e push. */
    public function aprovar(int $id, ExpoPush $expo): JsonResponse
    {
        $usuario = $this->cliente($id);
        if ($usuario->aprovacao !== Usuario::APROVACAO_APROVADO) {
            $usuario->forceFill(['aprovacao' => Usuario::APROVACAO_APROVADO, 'aprovacao_motivo' => null])->save();
            $this->avisar(fn () => Mail::to($usuario)->send(new AvisoCadastro('aprovado', $usuario)));
            $this->avisar(fn () => $this->push($expo, $usuario));
        }

        return response()->json(['aprovacao' => $usuario->aprovacao]);
    }

    /** POST /api/clientes/{id}/recusas (painel): recusa com motivo opcional e avisa por e-mail. */
    public function recusar(Request $request, int $id): JsonResponse
    {
        $motivo = $request->validate(['motivo' => 'nullable|string|max:500'])['motivo'] ?? null;
        $usuario = $this->cliente($id);
        // Clique duplo no painel não manda dois e-mails: só avisa se mudou algo.
        if ($usuario->aprovacao !== Usuario::APROVACAO_RECUSADO || $usuario->aprovacao_motivo !== ($motivo ?: null)) {
            $usuario->forceFill(['aprovacao' => Usuario::APROVACAO_RECUSADO, 'aprovacao_motivo' => $motivo ?: null])->save();
            $this->avisar(fn () => Mail::to($usuario)->send(new AvisoCadastro('recusado', $usuario)));
        }

        return response()->json(['aprovacao' => $usuario->aprovacao]);
    }

    private function cliente(int $id): Usuario
    {
        return Usuario::where('tipo_id', Usuario::TIPO_CLIENTE)->findOrFail($id);
    }

    private function push(ExpoPush $expo, Usuario $usuario): void
    {
        $tokens = DeviceToken::where('usuario_id', $usuario->id)->pluck('token');
        if ($tokens->isNotEmpty()) {
            $expo->enviar($tokens->map(fn ($t) => [
                'to' => $t, 'sound' => 'default',
                'title' => 'Seu cadastro foi aprovado!',
                'body' => 'Os preços de atacado já aparecem no app.',
                'data' => ['url' => '/'],
            ])->all());
        }
    }

    private function avisar(\Closure $aviso): void
    {
        try {
            $aviso();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
