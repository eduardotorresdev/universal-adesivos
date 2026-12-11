<?php

namespace App\Services;

use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class FiltroPreviewService
{
    public function __construct(private FiltroQueryBuilder $filtroQueryBuilder, private CategoriaService $categorias)
    {
    }

    public function preview(Request $request): array
    {
        $params = $request->input('filtros', []);
        $query = $this->baseQuery($request);

        $this->filtroQueryBuilder->aplicar($query, $params);

        $total = (clone $query)->count();
        $limit = min(max((int) $request->get('preview_limit', 8), 1), 20);

        return [
            'total' => $total,
            'produtos' => $query
                ->orderBy('title')
                ->limit($limit)
                ->get(),
            'filtros' => $this->optionPreviews($request, is_array($params) ? $params : []),
        ];
    }

    private function optionPreviews(Request $request, array $selectedParams): array
    {
        $filtros = Filtro::query()
            ->ativo()
            ->with(['Opcoes' => fn ($query) => $query->with('Filtro')->ativa()->orderBy('sort_order')->orderBy('label')])
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();

        $tipo = [
            'slug' => CategoriaService::FILTRO,
            'label' => CategoriaService::FILTRO_LABEL,
            'options' => $this->categorias->tipos(null, true)->where('status_id', 1)->map(
                fn ($categoria) => $this->previewOpcao($request, $selectedParams, CategoriaService::FILTRO, $categoria->slug, $categoria->title)
            )->values()->all(),
        ];

        return $filtros->map(function (Filtro $filtro) use ($request, $selectedParams) {
            return [
                'slug' => $filtro->slug,
                'label' => $filtro->label,
                'options' => $filtro->Opcoes->map(fn (FiltroOpcao $opcao) => $this->previewOpcao(
                    $request, $selectedParams, $filtro->slug, $opcao->slug, $this->optionLabel($opcao)
                ))->values()->all(),
            ];
        })->values()->prepend($tipo)->all();
    }

    private function previewOpcao(Request $request, array $selectedParams, string $filtroSlug, string $slug, string $label): array
    {
        $previewParams = $selectedParams;
        $previewParams[$filtroSlug] = [$slug];
        $query = $this->baseQuery($request);
        $this->filtroQueryBuilder->aplicar($query, $previewParams);
        $total = $query->count();

        return [
            'slug' => $slug,
            'label' => $label,
            'total' => $total,
            'selected' => in_array($slug, $this->selectedSlugs($selectedParams[$filtroSlug] ?? []), true),
            'disabled' => $total === 0,
        ];
    }

    private function baseQuery(Request $request): Builder
    {
        $query = Produto::query()
            ->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo'])
            ->whereHas('Categoria', function ($builder) {
                $builder->where('status_id', 1);
            })
            ->ativo()
            // Mesmo gate da listagem (ADR 0015): contagem não revela exclusivos.
            ->visivelPara($request->user('sanctum'));

        if ($request->filled('categoria_id')) {
            $query->where('categoria_id', $request->integer('categoria_id'));
        }

        if ($request->filled('categoria_slug')) {
            $categoriaSlug = $request->string('categoria_slug')->value();
            $query->whereHas('Categoria', function ($builder) use ($categoriaSlug) {
                $builder->where('slug', $categoriaSlug);
            });
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->value();
            $query->where('title', 'like', "%$search%");
        }

        if ($request->string('scope')->value() === 'promocoes') {
            $query->whereHas('Quantidade', function ($builder) {
                $builder->whereNotNull('prev_price');
            });
        }

        return $query;
    }

    private function selectedSlugs($value): array
    {
        return collect(Arr::wrap($value))
            ->flatten()
            ->map(fn ($item) => (string) $item)
            ->values()
            ->all();
    }

    private function optionLabel(FiltroOpcao $opcao): string
    {
        if ($opcao->Filtro?->slug !== 'ano') {
            return $opcao->label;
        }

        if ($opcao->ano_inicio === null && $opcao->ano_fim !== null) {
            return "Até {$opcao->ano_fim}";
        }

        if ($opcao->ano_inicio !== null && $opcao->ano_fim === null) {
            return "{$opcao->ano_inicio}+";
        }

        if ($opcao->ano_inicio !== null && $opcao->ano_fim !== null && $opcao->ano_inicio !== $opcao->ano_fim) {
            return "{$opcao->ano_inicio} a {$opcao->ano_fim}";
        }

        return $opcao->label;
    }
}
