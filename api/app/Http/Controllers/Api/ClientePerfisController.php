<?php

namespace App\Http\Controllers\Api;

use App\Actions\ExcluirConta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Site\AlterarSenhaRequest;
use App\Http\Requests\Site\ClienteRequest;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ClientePerfisController extends Controller
{
    public function show(Request $request)
    {
        $usuario = $request->user()->load(['Dados', 'Endereco.Cidade.Estado']);

        return response()->json([
            'data' => $this->serializeUsuario($usuario),
        ]);
    }

    public function update(ClienteRequest $request)
    {
        $dados = $request->validated();
        $usuario = $request->user();

        $acesso = [
            'nome' => $dados['nome'],
            'email' => $dados['email'],
        ];

        if (! empty($dados['senha'])) {
            $acesso['senha'] = $dados['senha'];
        }

        $usuario->update($acesso);

        $usuario->dados()->updateOrCreate(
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

        $usuario->endereco()->updateOrCreate(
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

        $usuario->load(['Dados', 'Endereco.Cidade.Estado']);

        return response()->json([
            'message' => 'Dados atualizados com sucesso',
            'data' => $this->serializeUsuario($usuario),
        ]);
    }

    public function senha(AlterarSenhaRequest $request)
    {
        $dados = $request->validated();
        $usuario = $request->user();

        if (! Hash::check($dados['senha_atual'], $usuario->senha)) {
            return response()->json([
                'message' => 'Senha atual incorreta',
                'errors' => ['senha_atual' => ['Senha atual incorreta']],
            ], 422);
        }

        $usuario->senha = $dados['senha'];
        $usuario->save();

        return response()->json(['message' => 'Senha atualizada com sucesso']);
    }

    /**
     * Exclusão da conta pelo próprio Cliente (#167). A confirmação (digitar EXCLUIR) é
     * do app; sem senha, porque quem entra só com Google pode não ter uma.
     */
    public function destroy(Request $request, ExcluirConta $excluirConta)
    {
        $usuario = $request->user();

        if ((int) $usuario->tipo_id !== Usuario::TIPO_CLIENTE) {
            return response()->json(['message' => 'Só o Cliente pode excluir a própria conta'], 403);
        }

        $excluirConta->executar($usuario);

        return response()->json(['message' => 'Conta excluída com sucesso']);
    }

    private function serializeUsuario($usuario): array
    {
        return [
            'id' => $usuario->id,
            'nome' => $usuario->nome,
            'nome_curto' => $usuario->nome_curto,
            'email' => $usuario->email,
            // Cadastro pelo login social não tem senha: o app troca "Alterar senha" por "Criar senha" (recuperação).
            'tem_senha' => $usuario->getAuthPassword() !== null,
            'aprovacao' => $usuario->aprovacao,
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
