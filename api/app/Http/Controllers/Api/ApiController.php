<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ApiController extends Controller
{
    protected $model;

    protected $relations = [];

    protected $where = [];

    protected $searchableColumns = [];

    protected $appends = [];

    protected $additionalOrders = [];

    /** Busca da tabela. Agrupada: o OR das colunas não pode vazar para o filtro/where, que entram depois com AND. */
    protected function buscar($query, string $search): void
    {
        $tabela = $this->model->getTable();
        $query->where(function ($busca) use ($tabela, $search) {
            foreach ($this->searchableColumns as $column) {
                $busca->orWhere(str_contains($column, '.') ? $column : "$tabela.$column", 'like', "%$search%");
            }
        });
    }

    public function table(Request $request)
    {
        $mainTableName = $this->model->getTable();
        $availableColumns = collect(Schema::getColumnListing($mainTableName));

        $offset = $request->get('offset', 0);
        $limit = $request->get('limit', 10);
        $orderColumn = $request->get('orderColumn', 'id');
        $orderDir = $request->get('orderDir', 'desc');
        $filterBy = $request->get('filterBy');
        $filterValue = $request->get('filterValue');

        $search = $request->get('search');

        $query = $this->model::query();
        $query->addSelect("$mainTableName.id as id");
        $related = new $this->model();

        foreach ($availableColumns as $column) {
            if ($column === 'id') {
                continue;
            }

            $query->addSelect("$mainTableName.$column as $column");
        }

        if ($availableColumns->search($orderColumn) === false) {
            $fields = explode('.', $orderColumn);
            $relation = $related->{$fields[0]}();
            $isMorph = property_exists($relation, 'morphType');
            $relationTableName = $related->{$fields[0]}()
                ->getRelated()
                ->getTable();

            if ($isMorph) {
                $query->leftJoin("$relationTableName as $fields[0]", function ($join) use (
                    $fields,
                    $related,
                    $relation,
                    $mainTableName
                ) {
                    $join->on(
                        "$fields[0].{$related->{$fields[0]}()->getForeignKeyName()}",
                        '=',
                        "$mainTableName.id"
                    );
                    $join->where("$fields[0].produto_type", $relation->getMorphClass());
                });

                $query->with($fields[0]);
            } elseif (! $this->joined($query, $relationTableName)) {
                $query->leftJoin(
                    "$relationTableName as $fields[0]",
                    "$mainTableName.{$related->{$fields[0]}()->getForeignKeyName()}",
                    '=',
                    "$fields[0].id"
                );

                $query->with($fields[0]);
                // $query->groupBy("$mainTableName.{$related->{$fields[0]}()->getForeignKeyName()}");
            }
        }

        $query->orderBy($orderColumn, $orderDir);

        foreach ($this->additionalOrders as $order) {
            $query->orderBy($order['column'], $order['dir']);
        }

        $totalItems = clone $query;

        if ($search) {
            // O total leva a mesma busca, senão page_count/total_items ignoram o termo.
            $this->buscar($query, $search);
            $this->buscar($totalItems, $search);
        }

        $this->filtroExtra($query, $request);
        $this->filtroExtra($totalItems, $request);

        if (count($this->where)) {
            $query->where($this->where[0], $this->where[1]);
            $totalItems->where($this->where[0], $this->where[1]);
        }

        if ($filterBy) {
            $query->where($filterBy, $filterValue);
            $totalItems->where($filterBy, $filterValue);
        }

        $results = $query->offset($offset)
            ->limit($limit)
            ->with($this->relations)
            ->get();
        $this->aposLista($results);
        $totalItems = $totalItems->count();

        return response()->json([
            'records' => $results,
            'page_count' => max(ceil($totalItems / $limit), 1),
            'total_items' => $totalItems,
        ]);
    }

    /** Gancho para acrescentar campos aos registros da página (já carregados). */
    protected function aposLista($registros): void
    {
    }

    /** Gancho de filtros específicos do recurso; é aplicado à lista e ao total (mesma contagem). */
    protected function filtroExtra($query, Request $request): void
    {
    }

    private function joined($query, $table)
    {
        $joins = $query->getQuery()->joins;
        if ($joins == null) {
            return false;
        }
        foreach ($joins as $join) {
            if ($join->table == $table) {
                return true;
            }
        }

        return false;
    }

    public function show($id)
    {
        $record = $this->model->find($id);

        abort_if(! $record, 404);

        $this->beforeShow($record);

        return response()->json($record);
    }

    public function destroy($id)
    {
        $model = $this->model->find($id);

        abort_if(! $model, 404);

        try {
            $this->beforeDestroy($model);

            $model->delete();

            return response()->json([
                'message' => 'Registro removido com sucesso',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage() ?
                    $e->getMessage() :
                    'Ocorreu um erro no momento da solicitação, tente novamente',
            ], 400);
        }
    }

    protected function beforeDestroy(Model $model)
    {
    }

    protected function beforeShow(Model $model)
    {
    }
}
