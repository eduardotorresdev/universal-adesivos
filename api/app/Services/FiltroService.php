<?php

namespace App\Services;

use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

class FiltroService
{
    private ?Usuario $cliente = null;

    public function __construct(private CategoriaService $categorias)
    {
    }

    /**
     * `$cliente` aplica o gate de exclusividade (ADR 0015, #181): opção cujos produtos
     * são todos exclusivos de Segmentos que o Cliente não tem não aparece — senão o
     * chip/filtro abre vazio no app.
     */
    public function listar(bool $includeDisabled = false, ?Usuario $cliente = null): array
    {
        $this->cliente = $cliente;
        $filtros = Filtro::query()
            ->with('Parent')
            ->when(! $includeDisabled, fn ($query) => $query->ativo())
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();

        $opcoes = FiltroOpcao::query()
            ->with(['Filtro', 'Parent'])
            ->when(! $includeDisabled, fn ($query) => $query->ativa())
            ->when(! $includeDisabled, function ($query) use ($cliente) {
                $query->whereHas('Produtos', function ($builder) use ($cliente) {
                    $builder->ativo()->visivelPara($cliente)->whereHas('Categoria', function ($categoria) {
                        $categoria->where('status_id', 1);
                    });
                });
            })
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get()
            ->groupBy('filtro_id');

        return $filtros->map(function (Filtro $filtro) use ($opcoes) {
            return [
                'id' => $filtro->id,
                'slug' => $filtro->slug,
                'label' => $filtro->label,
                'tipo' => $filtro->tipo,
                'parent_slug' => $filtro->Parent?->slug,
                'depends_on' => $filtro->Parent?->slug,
                'render_type' => $this->renderType($filtro),
                'options' => $this->opcoesTree($opcoes->get($filtro->id, collect())),
                'groups' => $this->groups($filtro),
            ];
        })->values()->prepend($this->tipoProduto($includeDisabled))->all();
    }

    /** Filtro "Tipo de produto" derivado das categorias de 1º nível; mesmo JSON de antes (1º por sort_order). */
    private function tipoProduto(bool $includeDisabled): array
    {
        return [
            'id' => 0,
            'slug' => CategoriaService::FILTRO,
            'label' => CategoriaService::FILTRO_LABEL,
            'tipo' => 'catalogo',
            'parent_slug' => null,
            'depends_on' => null,
            'render_type' => 'default',
            'options' => $this->categorias->tipos($this->cliente, $includeDisabled)->map(fn ($categoria) => [
                'id' => $categoria->id,
                'slug' => $categoria->slug,
                'label' => $categoria->title,
                'value' => $categoria->slug,
                'parent_slug' => null,
                'ano_inicio' => null,
                'ano_fim' => null,
                'metadata' => null,
                'children' => [],
            ])->values()->all(),
            'groups' => [],
        ];
    }

    private function groups(Filtro $filtro): array
    {
        if ($filtro->slug !== 'cilindrada') {
            return [];
        }

        return $this->cilindradaGroups();
    }

    private function cilindradaGroups(): array
    {
        // shortcut: join cru em `categorias` sem filtro de grupo; seguro porque entra por produtos.categoria_id (sempre `tipo`, ADR 0022). Revisar se a Fase 3 passar a ligar produto a nó de outro grupo.
        return DB::table('produto_filtro_opcoes as produto_cilindrada')
            ->join('filtro_opcoes as cilindrada', 'cilindrada.id', '=', 'produto_cilindrada.filtro_opcao_id')
            ->join('filtros as filtro_cilindrada', 'filtro_cilindrada.id', '=', 'cilindrada.filtro_id')
            ->join('produto_filtro_opcoes as produto_modelo', 'produto_modelo.produto_id', '=', 'produto_cilindrada.produto_id')
            ->join('filtro_opcoes as modelo', 'modelo.id', '=', 'produto_modelo.filtro_opcao_id')
            ->join('filtros as filtro_modelo', 'filtro_modelo.id', '=', 'modelo.filtro_id')
            ->leftJoin('filtro_opcoes as marca', 'marca.id', '=', 'modelo.parent_id')
            ->join('produtos', 'produtos.id', '=', 'produto_cilindrada.produto_id')
            ->join('categorias', 'categorias.id', '=', 'produtos.categoria_id')
            ->where('filtro_cilindrada.slug', 'cilindrada')
            ->where('filtro_modelo.slug', 'modelo_moto')
            ->where('cilindrada.is_active', true)
            ->where('modelo.is_active', true)
            ->where('produtos.status_id', 1)
            ->whereIn('produtos.id', Produto::query()->visivelPara($this->cliente)->select('produtos.id'))
            ->whereNull('produtos.deleted_at')
            ->where('categorias.status_id', 1)
            ->whereNull('categorias.deleted_at')
            ->groupBy('cilindrada.id', 'cilindrada.slug', 'cilindrada.label', 'modelo.id', 'modelo.slug', 'modelo.label', 'marca.slug')
            ->orderBy('cilindrada.label')
            ->orderBy('modelo.label')
            ->select([
                'cilindrada.id as cilindrada_id',
                'cilindrada.slug as cilindrada_slug',
                'cilindrada.label as cilindrada_label',
                'modelo.id as modelo_id',
                'modelo.slug as modelo_slug',
                'modelo.label as modelo_label',
                'marca.slug as marca_slug',
                DB::raw('count(distinct produto_cilindrada.produto_id) as total'),
            ])
            ->get()
            ->groupBy('cilindrada_slug')
            ->map(function ($rows) {
                $first = $rows->first();

                return [
                    'id' => $first->cilindrada_id,
                    'slug' => $first->cilindrada_slug,
                    'label' => $first->cilindrada_label,
                    'modelos' => $rows->map(fn ($row) => [
                        'id' => $row->modelo_id,
                        'slug' => $row->modelo_slug,
                        'label' => $row->modelo_label,
                        'marca_slug' => $row->marca_slug,
                        'total' => (int) $row->total,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    private function opcoesTree($opcoes, ?int $parentId = null): array
    {
        $opcaoIds = $opcoes->pluck('id');
        $items = $parentId === null
            ? $opcoes->filter(fn (FiltroOpcao $opcao) => $opcao->parent_id === null || ! $opcaoIds->contains($opcao->parent_id))
            : $opcoes->where('parent_id', $parentId);

        return $items
            ->map(function (FiltroOpcao $opcao) use ($opcoes) {
                return [
                    'id' => $opcao->id,
                    'slug' => $opcao->slug,
                    'label' => $this->label($opcao),
                    'value' => $opcao->valor,
                    'parent_slug' => $opcao->Parent?->slug,
                    'ano_inicio' => $opcao->ano_inicio,
                    'ano_fim' => $opcao->ano_fim,
                    'metadata' => $opcao->metadata,
                    'children' => $this->opcoesTree($opcoes, $opcao->id),
                ];
            })
            ->values()
            ->all();
    }

    private function label(FiltroOpcao $opcao): string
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

    private function renderType(Filtro $filtro): string
    {
        return match ($filtro->slug) {
            'ano' => 'year_range',
            'cor' => 'color_swatch',
            default => 'default',
        };
    }
}
