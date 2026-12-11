<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Categorias de 1º nível = "tipo de produto" da barra do app (ADR 0020, fase 1).
 * O contrato do filtro (`filtros[tipo_produto][]=slug`) continua o mesmo; só a origem mudou.
 */
class CategoriaService
{
    public const FILTRO = 'tipo_produto';

    public const FILTRO_LABEL = 'Tipo de produto';

    /**
     * Ativas, com ≥1 produto ativo e visível ao Cliente (ADR 0015) nela ou nas filhas ativas.
     * `$todas` (admin) ignora esses cortes.
     *
     * @return Collection<int, Categoria>
     */
    public function tipos(?Usuario $cliente, bool $todas = false): Collection
    {
        $query = Categoria::query()->whereNull('parent_id')->orderBy('ordem')->orderBy('title');

        if (! $todas) {
            $comProduto = fn (Builder $c) => $c->whereHas('Produtos', fn (Builder $p) => $p->ativo()->visivelPara($cliente));

            $query->ativo()->where(fn (Builder $q) => $comProduto($q)
                ->orWhereHas('Filhas', fn (Builder $f) => $comProduto($f->ativo())));
        }

        // Slug repetido não vira dois botões (o filtro soma as duas, ver idsDosTipos).
        return $query->get()->unique('slug')->values();
    }

    /**
     * Ids de `produtos.categoria_id` cobertos pelos tipos (a categoria + filhas ativas), ou
     * null se algum slug não é um tipo ativo.
     *
     * @param  string[]  $slugs
     * @return int[]|null
     */
    public function idsDosTipos(array $slugs): ?array
    {
        $slugs = array_unique($slugs);
        $raizes = Categoria::query()->ativo()->whereNull('parent_id')->whereIn('slug', $slugs)->with(['Filhas' => fn ($f) => $f->ativo()])->get();

        // Slug repetido entre categorias (o CMS não checa unicidade) não pode invalidar o tipo: conta slugs, não linhas.
        if ($raizes->pluck('slug')->unique()->count() !== count($slugs)) {
            return null;
        }

        return $raizes->flatMap(fn (Categoria $c) => $c->Filhas->pluck('id')->push($c->id))->all();
    }
}
