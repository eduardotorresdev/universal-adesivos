<?php

namespace App\Http\Controllers\Api;

use App\Enums\PublicoBrinde;
use App\Http\Requests\Api\RecomendacaoRequest;
use App\Models\Produto;
use App\Models\Recomendacao;
use App\Models\RecomendacaoEvento;
use App\Services\Recomendacao\MetricasRecomendacaoService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RecomendacoesController extends ApiController
{
    public $name = 'recomendacoes';

    public $label = 'Recomendações';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Recomendacao();
        $this->searchableColumns = ['gatilho_tipo'];
        $this->relations = ['produtoGatilho', 'categoriaGatilho', 'produtoRecomendado', 'segmento'];
    }

    public function index()
    {
        return response()->json(Recomendacao::orderByDesc('id')->with($this->relations)->get());
    }

    /**
     * Show com as relações carregadas — o `show` base devolve o modelo cru, e o
     * form de edição / cabeçalho do detalhe precisam do produto gatilho e do
     * recomendado já resolvidos para exibir os nomes ao abrir a regra.
     */
    public function show($id)
    {
        $recomendacao = Recomendacao::with($this->relations)->find($id);

        abort_if(! $recomendacao, 404);

        return response()->json($recomendacao);
    }

    public function store(RecomendacaoRequest $request)
    {
        Recomendacao::create($request->validated());

        return response()->json(['message' => 'Recomendação criada com sucesso']);
    }

    public function update($id, RecomendacaoRequest $request)
    {
        $recomendacao = Recomendacao::find($id);

        abort_if(! $recomendacao, 404);

        $dados = $request->validated();
        // Público final não-logado não carrega segmento, mesmo num PUT que não mande segmento_id (#121).
        if (($dados['publico'] ?? $recomendacao->publico->value) !== PublicoBrinde::Logado->value) {
            $dados['segmento_id'] = null;
        }
        $recomendacao->update($dados);

        return response()->json(['message' => 'Recomendação atualizada com sucesso']);
    }

    /**
     * Dashboard (D1/D5): funil global + quebra por regra e por produto recomendado.
     * Janela all-time por padrão, filtrável por `de`/`ate` sobre `created_at`.
     */
    public function metricas(Request $request, MetricasRecomendacaoService $service)
    {
        [$de, $ate] = $this->periodo($request);

        $linhas = RecomendacaoEvento::query()
            ->when($de, fn ($query) => $query->where('created_at', '>=', $de))
            ->when($ate, fn ($query) => $query->where('created_at', '<=', $ate))
            ->selectRaw('recomendacao_id, produto_recomendado_id, tipo, COUNT(*) as total')
            ->groupBy('recomendacao_id', 'produto_recomendado_id', 'tipo')
            ->get()
            ->map(fn ($linha) => $linha->toArray());

        $porRegra = $this->enriquecerPorRegra($service->porRegra($linhas));
        $porProduto = $this->enriquecerPorProduto($service->porProduto($linhas));

        // Série global diária p/ o gráfico de tendência do dashboard. Sem de/ate,
        // usa janela fixa de 30 dias (mesma assimetria do detalhe de regra, #93).
        $serieDe = $de ?? Carbon::now()->subDays(30)->startOfDay();
        $serieAte = $ate ?? Carbon::now()->endOfDay();

        $serieLinhas = RecomendacaoEvento::query()
            ->whereBetween('created_at', [$serieDe, $serieAte])
            ->selectRaw('DATE(created_at) as dia, tipo, COUNT(*) as total')
            ->groupBy('dia', 'tipo')
            ->get()
            ->map(fn ($linha) => $linha->toArray());

        return response()->json([
            'global' => $service->global($linhas),
            'serie' => $service->montarSerie($serieLinhas),
            'por_regra' => $porRegra,
            'por_produto' => $porProduto,
        ]);
    }

    /**
     * Detalhe de uma regra (D6): funil (all-time ou período) + série diária.
     * Sem `de`/`ate`, a série usa janela fixa de 30 dias para não devolver payload gigante;
     * o funil (counts) continua all-time — assimetria intencional (ADR 0012, emenda #93).
     */
    public function metricasRegra($id, Request $request, MetricasRecomendacaoService $service)
    {
        $regra = Recomendacao::withTrashed()->find($id);

        abort_if(! $regra, 404);

        [$de, $ate] = $this->periodo($request);

        $counts = RecomendacaoEvento::query()
            ->where('recomendacao_id', $id)
            ->when($de, fn ($query) => $query->where('created_at', '>=', $de))
            ->when($ate, fn ($query) => $query->where('created_at', '<=', $ate))
            ->selectRaw('tipo, COUNT(*) as total')
            ->groupBy('tipo')
            ->pluck('total', 'tipo')
            ->all();

        $serieDe = $de ?? Carbon::now()->subDays(30)->startOfDay();
        $serieAte = $ate ?? Carbon::now()->endOfDay();

        $serieLinhas = RecomendacaoEvento::query()
            ->where('recomendacao_id', $id)
            ->whereBetween('created_at', [$serieDe, $serieAte])
            ->selectRaw('DATE(created_at) as dia, tipo, COUNT(*) as total')
            ->groupBy('dia', 'tipo')
            ->get()
            ->map(fn ($linha) => $linha->toArray());

        return response()->json([
            'funil' => $service->montarFunil($counts),
            'serie' => $service->montarSerie($serieLinhas),
        ]);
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
        $regras = Recomendacao::withTrashed()
            ->with(['produtoGatilho', 'categoriaGatilho', 'produtoRecomendado', 'segmento'])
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
