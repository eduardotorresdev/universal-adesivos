<?php

namespace App\Services\Catalogo;

use App\Models\Produto;
use App\Models\Usuario;
use Illuminate\Support\Collection;

/**
 * Consulta stateless de produtos "vivos" do catálogo (ativos, categoria ativa,
 * não soft-deleted). Extraída do CartReconciler para ser reusada também pelo
 * BrindeResolver sem criar uma dependência indireta entre os dois.
 */
class LiveProdutoLookup
{
    /**
     * Produtos vivos com as relações da serialização do catálogo, indexados por id.
     *
     * `$cliente` liga o gate de exclusividade (ADR 0015 `Produto::visivelPara`):
     * `false` (default) preserva o comportamento antigo sem filtrar por Segmento —
     * usado por chamadores que não expõem o produto de volta a uma identidade
     * específica (ex.: score de similaridade do BrindeResolver). Passe `null`
     * (visitante) ou o `Usuario` autenticado nas superfícies que expõem produto a
     * alguém, para que exclusivo não vaze.
     */
    public function porIds(array $ids, Usuario|null|false $cliente = false): Collection
    {
        if (empty($ids)) {
            return collect();
        }

        $query = Produto::query()
            ->with(['Categoria', 'Fotos', 'Quantidades.QuantidadeTipo', 'Quantidade.QuantidadeTipo', 'FiltroOpcoes'])
            ->withCount('Segmentos')
            ->vivo()
            ->whereIn('id', array_values(array_unique($ids)));

        if ($cliente !== false) {
            $query->visivelPara($cliente);
        }

        return $query->get()->keyBy('id');
    }
}
