<?php

namespace App\Http\Controllers\Site;

use App\Actions\ExcluirConta;
use App\Actions\Feedback;
use App\Http\Controllers\Controller;
use App\Http\Requests\Site\ClienteRequest;
use App\Models\Cidade;
use App\Models\Estado;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MeusDadosController extends Controller
{
    public function index()
    {
        $usuario_id = auth()->user()->id;
        $usuario = Usuario::with(
            'dados',
            'endereco',
            'cidade',
            'cidade.estado',
            'dados.cidade'
        )->find($usuario_id);

        // Autocadastro (cadastro com aprovação) não tem endereço até o 1º pedido: vale a cidade informada no cadastro.
        $cidadeAtual = $usuario->cidade ?? $usuario->dados?->cidade;
        $estados = Estado::orderBy('nome', 'asc')->get();
        $cidades = $cidadeAtual ? Cidade::orderBy('nome', 'asc')->where('estado_id', $cidadeAtual->estado_id)->get() : collect();

        return view('site.meus-dados', compact('usuario', 'estados', 'cidades', 'cidadeAtual'));
    }

    public function update(ClienteRequest $request)
    {
        $dados = $request->validated();

        $usuario = Auth::getUser();

        $acesso = [
            'nome' => $dados['nome'],
            'email' => $dados['email'],
        ];

        if (! empty($dados['senha'])) {
            $acesso['senha'] = $dados['senha'];
        }

        $usuario->update($acesso);

        $usuario->dados->update([
            'tipo_pessoa' => $dados['tipo_pessoa'],
            'cpf_cnpj' => $dados['cpf_cnpj'],
            'rg_ie' => $dados['rg_ie'] ?? null,
            'contato' => $dados['contato'] ?? null,
            'telefone' => $dados['telefone'] ?? null,
            'whatsapp' => $dados['whatsapp'] ?? null,
            'usuario_id' => $usuario->id,
        ]);

        $usuario->endereco()->updateOrCreate([], [
            'cep' => $dados['cep'] ?? null,
            'logradouro' => $dados['logradouro'],
            'numero' => $dados['numero'] ?? null,
            'bairro' => $dados['bairro'],
            'complemento' => $dados['complemento'] ?? null,
            'cidade_id' => $dados['cidade_id'],
            'usuario_id' => $usuario->id,
        ]);

        session()->flash('notification', [
            'message' => 'Dados atualizados com sucesso',
            'className' => 'success',
        ]);

        return redirect()->route('meus-dados');
    }

    /**
     * Exclusão da conta pelo próprio Cliente no site (#154), com o mesmo efeito do app
     * (`DELETE /api/perfis`): confirmação digitando EXCLUIR, ExcluirConta, logout.
     */
    public function destroy(Request $request, ExcluirConta $excluirConta)
    {
        $request->validate(
            ['confirmacao' => ['required', 'in:EXCLUIR']],
            ['confirmacao.*' => 'Digite EXCLUIR para confirmar a exclusão da conta'],
        );

        $usuario = $request->user();
        abort_unless((int) $usuario->tipo_id === Usuario::TIPO_CLIENTE, 403);

        $excluirConta->executar($usuario);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Feedback::create('Conta excluída com sucesso');
        $request->session()->flash('conta_excluida', true);

        return redirect()->route('exclusao-de-conta');
    }
}
