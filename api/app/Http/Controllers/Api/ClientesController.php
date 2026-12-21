<?php

namespace App\Http\Controllers\Api;

use App\Actions\ExcluirConta;
use App\Http\Requests\Api\ClienteRequest;
use App\Mail\AtivacaoConta;
use App\Models\Usuario;
use App\Models\UsuarioDado;
use App\Models\UsuarioEndereco;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ClientesController extends ApiController
{
    public $name = 'clientes';

    public $label = 'Clientes';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    const TOKEN_TTL = 3; // horas

    public function __construct()
    {
        $this->model = new Usuario();
        $this->relations = ['Status'];
        $this->where = ['tipo_id', 2];
        $this->searchableColumns = ['nome'];
    }

    protected function beforeShow(Model $model)
    {
        $model->where('tipo_id', 2);
        $model->Dados;
        // Autocadastro (cadastro com aprovação) não tem endereço até o 1º pedido: só a cidade em `dados`.
        $model->Endereco?->Cidade;
        $model->Dados?->Cidade;

        return $model;
    }

    public function store(ClienteRequest $request)
    {
        $dados = $request->validated();

        // Registros + e-mail de ativação numa transação: sem o e-mail o cliente fica sem
        // senha e sem como ativar (não há reenvio), e o e-mail duplicado impede recriar.
        // SMTP falhou → nada é gravado e o admin tenta de novo.
        try {
            DB::transaction(function () use ($dados) {
                $usuario = Usuario::create([
                    'tipo_id' => 2,
                    'status_id' => $dados['status_id'],
                    // Cadastrado pela loja no painel: já nasce aprovado (a fila é para o autocadastro).
                    'aprovacao' => Usuario::APROVACAO_APROVADO,
                    'nome' => $dados['nome'],
                    'email' => $dados['email'],
                    'senha' => null,
                    'usuario_id' => auth()->user()->id,
                ]);

                UsuarioDado::create([
                    'tipo_pessoa' => $dados['tipo_pessoa'],
                    'cpf_cnpj' => $dados['cpf_cnpj'],
                    'rg_ie' => $dados['rg_ie'] ?? null,
                    'contato' => $dados['contato'] ?? null,
                    'telefone' => $dados['telefone'] ?? null,
                    'whatsapp' => $dados['whatsapp'] ?? null,
                    'usuario_id' => $usuario->id,
                ]);

                UsuarioEndereco::create([
                    'cep' => $dados['cep'] ?? null,
                    'logradouro' => $dados['logradouro'],
                    'numero' => $dados['numero'] ?? null,
                    'bairro' => $dados['bairro'],
                    'complemento' => $dados['complemento'] ?? null,
                    'cidade_id' => $dados['cidade_id'],
                    'usuario_id' => $usuario->id,
                ]);

                $token = UsuarioToken::create([
                    'status_id' => 1,
                    'tipo' => 'activation',
                    'token' => md5(Hash::make($dados['email'].date('hmYHis'))),
                    'data_validade' => Carbon::now()->addHours(self::TOKEN_TTL),
                    'usuario_id' => $usuario->id,
                ]);

                Mail::to($usuario)->send(new AtivacaoConta($token->token));
            });
        } catch (TransportExceptionInterface $e) {
            report($e);

            return response()->json([
                'message' => 'Não foi possível enviar o e-mail de ativação, então o cliente não foi cadastrado. Tente novamente.',
            ], 503);
        }

        return response()->json([
            'message' => 'Cliente cadastrado com sucesso! Um e-mail para cadastro da senha e ativação da conta foi enviado para o cliente. Essa operação terá uma validade de '.self::TOKEN_TTL.' horas.',
        ]);
    }

    public function update($id, ClienteRequest $request)
    {
        $dados = $request->validated();

        // Só Cliente: sem o filtro, editar um id de admin o convertia em Cliente.
        $usuario = Usuario::where('tipo_id', 2)->find($id);

        abort_if(! $usuario, 404);

        // Sem `senha`: editar o cadastro no painel não pode apagar a senha do
        // Cliente (antes gravava null e ele perdia o acesso).
        $usuario->update([
            'status_id' => $dados['status_id'],
            'nome' => $dados['nome'],
            'email' => $dados['email'],
        ]);

        $usuario->Dados()->updateOrCreate(
            ['usuario_id' => $usuario->id],
            [
                'tipo_pessoa' => $dados['tipo_pessoa'],
                'cpf_cnpj' => $dados['cpf_cnpj'],
                'rg_ie' => $dados['rg_ie'] ?? null,
                'contato' => $dados['contato'] ?? null,
                'telefone' => $dados['telefone'] ?? null,
                'whatsapp' => $dados['whatsapp'] ?? null,
            ]
        );

        $usuario->Endereco()->updateOrCreate(
            ['usuario_id' => $usuario->id],
            [
                'cep' => $dados['cep'] ?? null,
                'logradouro' => $dados['logradouro'],
                'numero' => $dados['numero'] ?? null,
                'bairro' => $dados['bairro'],
                'complemento' => $dados['complemento'] ?? null,
                'cidade_id' => $dados['cidade_id'],
            ]
        );

        return response()->json([
            'message' => 'Cliente atualizado com sucesso',
        ]);
    }

    /**
     * Excluir um Cliente pelo CMS é a mesma exclusão de conta do app (ExcluirConta):
     * apaga e anonimiza os dados pessoais, encerra as sessões, libera o e-mail e mantém
     * os pedidos sem os dados pessoais. Antes era só o soft delete genérico, que deixava
     * tudo no banco.
     *
     * Irreversível, então a permissão `delete clientes` é conferida aqui (o CMS só
     * esconde o menu) e o id precisa ser de Cliente: admin ou Contato dá 404.
     */
    public function destroy($id)
    {
        $usuario = request()->user();

        abort_unless(
            (int) $usuario->tipo_id === Usuario::TIPO_ADMIN
                && $usuario->checkPermissionTo("delete {$this->name}", 'cms'),
            403,
            'Você não tem permissão para remover clientes'
        );

        $cliente = Usuario::where('tipo_id', Usuario::TIPO_CLIENTE)->find($id);

        abort_if(! $cliente, 404);

        app(ExcluirConta::class)->executar($cliente);

        return response()->json([
            'message' => 'Cliente excluído e dados pessoais anonimizados',
        ]);
    }
}
