<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\CupomRequest;
use App\Models\Cupom;
use App\Models\CupomUso;
use Illuminate\Http\Request;

class CuponsController extends ApiController
{
    public $name = 'cupons';

    public $label = 'Cupons';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Cupom();
        $this->searchableColumns = ['codigo'];
    }

    public function index()
    {
        return response()->json(Cupom::orderByDesc('id')->get());
    }

    public function store(CupomRequest $request)
    {
        Cupom::create($request->validated());

        return response()->json(['message' => 'Cupom criado com sucesso']);
    }

    public function update($id, CupomRequest $request)
    {
        $cupom = Cupom::find($id);

        abort_if(! $cupom, 404);

        $cupom->update($request->validated());

        return response()->json(['message' => 'Cupom atualizado com sucesso']);
    }

    public function usos($id, Request $request)
    {
        $cupom = Cupom::find($id);

        abort_if(! $cupom, 404);

        // Filtro opcional de período (?de=YYYY-MM-DD&ate=YYYY-MM-DD) para o
        // seletor de período da aba de métricas do CMS.
        $de = $request->query('de');
        $ate = $request->query('ate');

        $usos = CupomUso::where('cupom_id', $id)
            ->with(['usuario:id,nome,email', 'pedido:id,desconto'])
            ->when($de, fn ($q) => $q->whereDate('created_at', '>=', $de))
            ->when($ate, fn ($q) => $q->whereDate('created_at', '<=', $ate))
            ->orderByDesc('created_at')
            ->get();

        // Soma só pedidos vivos (Pedido usa SoftDeletes; a relação devolve
        // null para pedido cancelado): o resgate segue listado em `usos`, mas
        // sai do desconto total — divergência esperada, não um bug.
        $descontoTotal = $usos->sum(fn ($u) => (float) ($u->pedido->desconto ?? 0));

        // Quando há resgates mas nenhum pedido vivo tem desconto persistido,
        // o total não é computável — devolve null (o CMS mostra "—") em vez
        // de um falso R$ 0,00.
        $descontoComputavel = $usos->isEmpty()
            || $usos->contains(fn ($u) => $u->pedido && $u->pedido->desconto !== null);

        $serie = $usos
            ->groupBy(fn ($u) => $u->created_at?->toDateString())
            ->map(fn ($grupo, $dia) => [
                'dia' => $dia,
                'resgates' => $grupo->count(),
                'desconto' => $grupo->sum(fn ($u) => (float) ($u->pedido->desconto ?? 0)),
            ])
            ->values()
            ->sortBy('dia')
            ->values();

        return response()->json([
            'resumo' => [
                'total_usos' => $usos->count(),
                'desconto_total' => $descontoComputavel ? $descontoTotal : null,
                // Compradores distintos: cliente logado conta pelo id;
                // convidado conta pelo par nome/telefone do buffer do
                // checkout — antes convidados eram ignorados e o KPI ficava
                // em 0 mesmo com resgates.
                'clientes_unicos' => $usos
                    ->map(fn ($u) => $u->usuario_id !== null
                        ? 'usuario:'.$u->usuario_id
                        : 'convidado:'.mb_strtolower(trim((string) $u->nome)).'|'.preg_replace('/\D+/', '', (string) $u->telefone))
                    ->unique()
                    ->count(),
            ],
            'serie' => $serie,
            'usos' => $usos->map(fn ($u) => [
                'convidado' => $u->usuario_id === null,
                'cliente' => $u->usuario?->nome ?? $u->nome,
                'contato' => $u->usuario?->email ?? $u->telefone,
                'pedido_id' => $u->pedido_id,
                'desconto' => $u->pedido?->desconto,
                'data' => $u->created_at?->toDateString(),
            ]),
        ]);
    }
}
