<?php

namespace App\Http\Controllers\Api;

use App\Enums\PublicoBrinde;
use App\Http\Requests\Api\BrindeRequest;
use App\Models\Brinde;
use App\Models\BrindeEvento;
use App\Models\BrindeResgate;
use App\Models\Produto;
use App\Services\Recomendacao\MetricasRecomendacaoService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BrindesController extends ApiController
{
    public $name = 'brindes';

    public $label = 'Brindes';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Brinde();
        $this->searchableColumns = ['nome'];
        $this->relations = ['categoriaGatilho', 'produtoGatilho', 'produtoBrinde', 'segmento'];
    }

    public function index()
    {
        return response()->json(Brinde::orderByDesc('id')->with($this->relations)->get());
    }

    /**
     * Show com as relações carregadas — o `show` base devolve o modelo cru, e o
     * form de edição / cabeçalho do detalhe precisam da categoria e dos produtos
     * (gatilho e brinde) já resolvidos para exibir os nomes ao abrir a regra.
     */
    public function show($id)
    {
        $brinde = Brinde::with($this->relations)->find($id);

        abort_if(! $brinde, 404);

        return response()->json($brinde);
    }

    public function store(BrindeRequest $request)
    {
        Brinde::create($request->validated());

        return response()->json(['message' => 'Brinde criado com sucesso']);
    }

    public function update($id, BrindeRequest $request)
    {
        $brinde = Brinde::find($id);

        abort_if(! $brinde, 404);

        $dados = $request->validated();
        // Público não-logado não carrega segmento, mesmo num PUT que não mande segmento_id (#122).
        if ($dados['publico'] !== PublicoBrinde::Logado->value) {
            $dados['segmento_id'] = null;
        }
        $brinde->update($dados);

        return response()->json(['message' => 'Brinde atualizado com sucesso']);
    }

    /**
     * Dashboard do funil do Brinde (#95): global + quebra por regra (`brinde_id`) e por
     * produto-brinde (`produto_brinde_id`). Reusa `MetricasRecomendacaoService` (agnóstico
     * de domínio). A conversão NÃO é um evento: vem de `brinde_resgates`, reconciliada como
     * linhas sintéticas `tipo='conversao'` e concatenada às linhas de `brinde_eventos`
     * (disparo/servida/vista) antes de montar o funil — sem duplicar. Ver adendo ADR 0011.
     */
    public function metricas(Request $request, MetricasRecomendacaoService $service)
    {
        [$de, $ate] = $this->periodo($request);

        $eventoLinhas = BrindeEvento::query()
            ->when($de, fn ($query) => $query->where('created_at', '>=', $de))
            ->when($ate, fn ($query) => $query->where('created_at', '<=', $ate))
            ->selectRaw('brinde_id, produto_brinde_id, tipo, COUNT(*) as total')
            ->groupBy('brinde_id', 'produto_brinde_id', 'tipo')
            ->get()
            ->map(fn ($linha) => $linha->toArray());

        $linhas = $eventoLinhas->concat($this->conversaoLinhas($de, $ate));

        $porRegra = $this->enriquecerPorRegra($service->porChave($linhas, 'brinde_id'));
        $porProduto = $this->enriquecerPorProduto($service->porChave($linhas, 'produto_brinde_id'));

        $serieDe = $de ?? Carbon::now()->subDays(30)->startOfDay();
        $serieAte = $ate ?? Carbon::now()->endOfDay();

        $serieLinhas = BrindeEvento::query()
            ->whereBetween('created_at', [$serieDe, $serieAte])
            ->selectRaw('DATE(created_at) as dia, tipo, COUNT(*) as total')
            ->groupBy('dia', 'tipo')
            ->get()
            ->map(fn ($linha) => $linha->toArray())
            ->concat($this->conversaoSerie($serieDe, $serieAte));

        return response()->json([
            'global' => $service->global($linhas),
            'serie' => $service->montarSerie($serieLinhas),
            'por_regra' => $porRegra,
            'por_produto' => $porProduto,
        ]);
    }

    /**
     * Detalhe de uma regra (#95): funil (all-time ou período) + série diária. Espelha
     * a assimetria do cross-sell — funil (counts) all-time, série limitada a 30 dias sem
     * `de`/`ate`. Conversão da regra vem de `brinde_resgates` (COUNT por `brinde_id`).
     */
    public function metricasRegra($id, Request $request, MetricasRecomendacaoService $service)
    {
        $brinde = Brinde::withTrashed()->find($id);

        abort_if(! $brinde, 404);

        [$de, $ate] = $this->periodo($request);

        $counts = BrindeEvento::query()
            ->where('brinde_id', $id)
            ->when($de, fn ($query) => $query->where('created_at', '>=', $de))
            ->when($ate, fn ($query) => $query->where('created_at', '<=', $ate))
            ->selectRaw('tipo, COUNT(*) as total')
            ->groupBy('tipo')
            ->pluck('total', 'tipo')
            ->all();

        $counts['conversao'] = BrindeResgate::query()
            ->where('brinde_id', $id)
            ->when($de, fn ($query) => $query->where('created_at', '>=', $de))
            ->when($ate, fn ($query) => $query->where('created_at', '<=', $ate))
            ->count();

        $serieDe = $de ?? Carbon::now()->subDays(30)->startOfDay();
        $serieAte = $ate ?? Carbon::now()->endOfDay();

        $serieLinhas = BrindeEvento::query()
            ->where('brinde_id', $id)
            ->whereBetween('created_at', [$serieDe, $serieAte])
            ->selectRaw('DATE(created_at) as dia, tipo, COUNT(*) as total')
            ->groupBy('dia', 'tipo')
            ->get()
            ->map(fn ($linha) => $linha->toArray())
            ->concat($this->conversaoSerie($serieDe, $serieAte, $id));

        return response()->json([
            'funil' => $service->montarFunil($counts),
            'serie' => $service->montarSerie($serieLinhas),
        ]);
    }

    /**
     * Conversão reconciliada de `brinde_resgates` como linhas `{brinde_id, produto_brinde_id,
     * tipo:'conversao', total}` — o eixo por-produto vem do JOIN em `brindes.brinde_produto_id`
     * (raw join, sem o soft-delete scope, p/ contar resgates de regras já removidas).
     */
    private function conversaoLinhas($de, $ate)
    {
        return BrindeResgate::query()
            ->join('brindes', 'brindes.id', '=', 'brinde_resgates.brinde_id')
            ->when($de, fn ($query) => $query->where('brinde_resgates.created_at', '>=', $de))
            ->when($ate, fn ($query) => $query->where('brinde_resgates.created_at', '<=', $ate))
            ->selectRaw("brinde_resgates.brinde_id, brindes.brinde_produto_id as produto_brinde_id, 'conversao' as tipo, COUNT(*) as total")
            ->groupBy('brinde_resgates.brinde_id', 'brindes.brinde_produto_id')
            ->get()
            ->map(fn ($linha) => $linha->toArray());
    }

    private function conversaoSerie($de, $ate, ?int $brindeId = null)
    {
        return BrindeResgate::query()
            ->whereBetween('created_at', [$de, $ate])
            ->when($brindeId, fn ($query) => $query->where('brinde_id', $brindeId))
            ->selectRaw("DATE(created_at) as dia, 'conversao' as tipo, COUNT(*) as total")
            ->groupBy('dia')
            ->get()
            ->map(fn ($linha) => $linha->toArray());
    }

    private function periodo(Request $request): array
    {
        $request->validate([
            'de' => ['sometimes', 'date'],
            'ate' => ['sometimes', 'date'],
        ]);

        $de = $request->filled('de') ? Carbon::parse($request->string('de')->value())->startOfDay() : null;
        $ate = $request->filled('ate') ? Carbon::parse($request->string('ate')->value())->endOfDay() : null;

        return [$de, $ate];
    }

    private function enriquecerPorRegra(array $porRegra): array
    {
        $regras = Brinde::withTrashed()
            ->with(['produtoGatilho', 'categoriaGatilho', 'produtoBrinde'])
            ->whereIn('id', array_column($porRegra, 'id'))
            ->get()
            ->keyBy('id');

        return collect($porRegra)
            ->map(fn (array $item) => array_merge($item, ['regra' => $regras->get($item['id'])]))
            ->values()
            ->all();
    }

    private function enriquecerPorProduto(array $porProduto): array
    {
        $produtos = Produto::withTrashed()
            ->whereIn('id', array_column($porProduto, 'id'))
            ->get(['id', 'title'])
            ->keyBy('id');

        return collect($porProduto)
            ->map(fn (array $item) => array_merge($item, ['produto' => $produtos->get($item['id'])]))
            ->values()
            ->all();
    }
}
