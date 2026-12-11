<?php

namespace App\Services;

use App\Models\Filtro;
use App\Models\FiltroOpcao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class FiltroQueryBuilder
{
    public function __construct(private CategoriaService $categorias)
    {
    }

    public function aplicar(Builder $query, $params): Builder
    {
        if (! is_array($params)) {
            throw ValidationException::withMessages([
                'filtros' => 'Filtros devem ser enviados como objeto.',
            ]);
        }

        if (! count($params)) {
            return $query;
        }

        foreach ($params as $filtroSlug => $opcaoSlugs) {
            $opcaoSlugs = collect(Arr::wrap($opcaoSlugs))
                ->flatten()
                ->filter(fn ($value) => is_string($value) || is_numeric($value))
                ->map(fn ($value) => (string) $value)
                ->filter()
                ->values()
                ->all();

            if (! count($opcaoSlugs)) {
                continue;
            }

            if ($filtroSlug === CategoriaService::FILTRO) {
                $ids = $this->categorias->idsDosTipos($opcaoSlugs);
                if ($ids === null) {
                    throw ValidationException::withMessages([
                        "filtros.$filtroSlug" => 'Opção de filtro inválida.',
                    ]);
                }
                $query->whereIn('produtos.categoria_id', $ids);

                continue;
            }

            $filtro = Filtro::query()
                ->ativo()
                ->where('slug', $filtroSlug)
                ->first();

            if (! $filtro) {
                throw ValidationException::withMessages([
                    "filtros.$filtroSlug" => 'Filtro inválido.',
                ]);
            }

            $existentes = FiltroOpcao::query()
                ->where('filtro_id', $filtro->id)
                ->whereIn('slug', $opcaoSlugs)
                ->get();

            // Slug que não existe continua sendo erro; o desativado pelo admin existe, só não casa com produto nenhum.
            if ($existentes->count() !== count(array_unique($opcaoSlugs))) {
                throw ValidationException::withMessages([
                    "filtros.$filtroSlug" => 'Opção de filtro inválida.',
                ]);
            }
            $opcoes = $existentes->where('is_active', true)->values();
            if ($opcoes->isEmpty()) {
                $query->whereRaw('1 = 0');

                continue;
            }

            if ($filtro->slug === 'ano') {
                $this->aplicarFiltroAno($query, $filtro, $opcoes);

                continue;
            }

            $opcaoIds = $opcoes->pluck('id')->all();
            $query->whereExists(function ($builder) use ($opcaoIds) {
                $builder->selectRaw('1')
                    ->from('produto_filtro_opcoes')
                    ->whereColumn('produto_filtro_opcoes.produto_id', 'produtos.id')
                    ->whereIn('produto_filtro_opcoes.filtro_opcao_id', $opcaoIds);
            });
        }

        return $query;
    }

    private function aplicarFiltroAno(Builder $query, Filtro $filtro, $opcoes): void
    {
        $query->whereExists(function ($builder) use ($filtro, $opcoes) {
            $builder->selectRaw('1')
                ->from('produto_filtro_opcoes')
                ->join('filtro_opcoes', 'filtro_opcoes.id', '=', 'produto_filtro_opcoes.filtro_opcao_id')
                ->whereColumn('produto_filtro_opcoes.produto_id', 'produtos.id')
                ->where('filtro_opcoes.filtro_id', $filtro->id)
                ->where(function ($ranges) use ($opcoes) {
                    foreach ($opcoes as $opcao) {
                        $ranges->orWhere(function ($range) use ($opcao) {
                            $range
                                ->where(function ($start) use ($opcao) {
                                    if ($opcao->ano_fim === null) {
                                        return;
                                    }

                                    $start->whereNull('filtro_opcoes.ano_inicio')
                                        ->orWhere('filtro_opcoes.ano_inicio', '<=', $opcao->ano_fim);
                                })
                                ->where(function ($end) use ($opcao) {
                                    if ($opcao->ano_inicio === null) {
                                        return;
                                    }

                                    $end->whereNull('filtro_opcoes.ano_fim')
                                        ->orWhere('filtro_opcoes.ano_fim', '>=', $opcao->ano_inicio);
                                });
                        });
                    }
                });
        });
    }
}
