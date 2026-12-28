<?php

namespace App\Http\Controllers\Api;

use App\Enums\AgendamentoCampanha;
use App\Enums\CanalCampanha;
use App\Enums\StatusCampanha;
use App\Http\Requests\Api\CampanhaRequest;
use App\Models\Campanha;
use App\Models\Usuario;
use App\Services\Campanha\CampanhaPublico;
use App\Services\Campanha\EnvioDeCampanha;
use App\Services\Campanha\ExpoIndisponivel;
use Illuminate\Http\Request;

class CampanhasController extends ApiController
{
    public $name = 'campanhas';

    public $label = 'Campanhas';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Campanha();
        $this->searchableColumns = ['titulo'];
        $this->relations = ['cupom'];
    }

    public function index()
    {
        return response()->json(Campanha::orderByDesc('id')->with($this->relations)->get());
    }

    /**
     * Show com o cupom carregado — o `show` base devolve o modelo cru, e o form
     * de edição precisa do cupom resolvido para exibir o vínculo ao abrir a campanha.
     */
    public function show($id)
    {
        $campanha = Campanha::with($this->relations)->find($id);

        abort_if(! $campanha, 404);

        return response()->json($campanha);
    }

    public function store(CampanhaRequest $request)
    {
        // Toda campanha nasce rascunho; o envio é `POST campanhas/{id}/envios` (#102).
        Campanha::create(array_merge($request->validated(), ['status' => 'rascunho']));

        return response()->json(['message' => 'Campanha criada com sucesso']);
    }

    public function update($id, CampanhaRequest $request)
    {
        $campanha = Campanha::find($id);

        abort_if(! $campanha, 404);

        $this->exigirRascunho($campanha);

        $campanha->update($request->validated());

        return response()->json(['message' => 'Campanha atualizada com sucesso']);
    }

    public function destroy($id)
    {
        $campanha = Campanha::find($id);

        abort_if(! $campanha, 404);

        // Campanha que falhou pode sair da lista; enviada ou em envio, não.
        abort_if(
            ! in_array($campanha->status, [StatusCampanha::Rascunho->value, StatusCampanha::Falhou->value], true),
            409,
            'Campanha enviada ou em envio não pode ser removida.'
        );

        return parent::destroy($id);
    }

    /** Quantos aparelhos recebem: alimenta a confirmação do botão "Enviar campanha" (#102). */
    public function destinatarios($id)
    {
        $campanha = Campanha::findOrFail($id);

        return response()->json(['total' => CampanhaPublico::query($campanha)->count()]);
    }

    /**
     * Reserva a campanha para o comando `campanhas:enviar` (#102, ADR 0023). A troca
     * rascunho→enviando é atômica: dois cliques (ou dois admins) não enviam duas vezes.
     */
    public function envios($id)
    {
        $campanha = Campanha::findOrFail($id);

        $this->exigirNotificacoes($campanha);

        abort_if(
            $campanha->agendamento_tipo === AgendamentoCampanha::Recorrente,
            422,
            'Campanha recorrente ainda não pode ser enviada: o envio recorrente ainda não existe.'
        );

        // agendado_para guarda o horário de Brasília digitado no painel (o app roda em UTC).
        $agendada = $campanha->agendado_para;
        if ($agendada && $agendada->format('Y-m-d H:i:s') > now('America/Sao_Paulo')->format('Y-m-d H:i:s')) {
            abort(422, 'Esta campanha está agendada para '.$agendada->format('d/m H:i')
                .'. O envio agendado ainda não existe: limpe a data para enviar agora.');
        }

        $total = CampanhaPublico::query($campanha)->count();

        abort_if($total === 0, 422, 'Nenhum aparelho recebe esta campanha.');

        $reservou = Campanha::whereKey($campanha->id)
            ->where('status', StatusCampanha::Rascunho->value)
            ->update(['status' => StatusCampanha::Enviando->value, 'updated_at' => now()]);

        abort_if($reservou === 0, 409, 'Esta campanha já foi enviada ou está em envio.');

        return response()->json(['total' => $total], 202);
    }

    /** Envio de teste, na hora, para os aparelhos de um Cliente; não mexe no status (#102). */
    public function testes($id, Request $request, EnvioDeCampanha $envio)
    {
        $campanha = Campanha::findOrFail($id);

        $dados = $request->validate(
            ['email' => ['required', 'email']],
            ['email.required' => 'Informe o e-mail de quem recebe o teste.', 'email.email' => 'Informe um e-mail válido.']
        );

        $this->exigirNotificacoes($campanha);

        $usuario = Usuario::where('email', $dados['email'])->first();
        $tokens = $usuario ? CampanhaPublico::doCliente($usuario->id)->get() : collect();

        abort_if($tokens->isEmpty(), 422, 'Nenhum aparelho deste e-mail recebe ofertas. No app, ligue “Ofertas por notificação” em Minha conta.');

        try {
            return response()->json($envio->testar($campanha, $tokens));
        } catch (ExpoIndisponivel $e) {
            report($e);

            return response()->json(['message' => 'O serviço de notificações não respondeu. Tente de novo em instantes.'], 503);
        }
    }

    private function exigirRascunho(Campanha $campanha): void
    {
        abort_if(
            $campanha->status !== StatusCampanha::Rascunho->value,
            409,
            'Campanha enviada ou em envio não pode ser alterada.'
        );
    }

    private function exigirNotificacoes(Campanha $campanha): void
    {
        abort_if(
            ! in_array(CanalCampanha::Notificacoes->value, $campanha->canais ?? [], true),
            422,
            'Envio por WhatsApp não disponível.'
        );
    }
}
