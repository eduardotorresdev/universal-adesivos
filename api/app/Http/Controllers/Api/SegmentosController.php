<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SegmentoRequest;
use App\Models\Brinde;
use App\Models\Produto;
use App\Models\Recomendacao;
use App\Models\Segmento;
use App\Models\Usuario;
use App\Services\CategoriaArvoreService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SegmentosController extends ApiController
{
    public $name = 'segmentos';

    public $label = 'Segmentos';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Segmento();
        $this->searchableColumns = ['nome'];
    }

    public function index()
    {
        return response()->json(
            Segmento::withCount(['clientes', 'produtos'])->orderByDesc('id')->get()
        );
    }

    /**
     * Override do table genérico: a listagem do CMS exibe colunas de contagem
     * (clientes_count/produtos_count), que o ApiController@table não sabe montar
     * (não tem hook de withCount). Mantém o contrato {records, page_count,
     * total_items} e os params offset/limit/orderColumn/orderDir/search.
     */
    public function table(Request $request)
    {
        $offset = (int) $request->get('offset', 0);
        $limit = max((int) $request->get('limit', 10), 1);
        $orderColumn = $request->get('orderColumn', 'id');
        $orderDir = $request->get('orderDir', 'desc');
        $search = $request->get('search');

        $query = Segmento::query()->withCount(['clientes', 'produtos']);

        if ($search) {
            $query->where('nome', 'like', "%$search%");
        }

        $totalItems = (clone $query)->count();

        $records = $query
            ->orderBy($orderColumn, $orderDir)
            ->offset($offset)
            ->limit($limit)
            ->get();

        return response()->json([
            'records' => $records,
            'page_count' => (int) max(ceil($totalItems / $limit), 1),
            'total_items' => $totalItems,
        ]);
    }

    public function store(SegmentoRequest $request)
    {
        Segmento::create($request->validated());

        return response()->json(['message' => 'Segmento criado com sucesso']);
    }

    public function update($id, SegmentoRequest $request)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $segmento->update($request->validated());

        return response()->json(['message' => 'Segmento atualizado com sucesso']);
    }

    protected function beforeShow(Model $model)
    {
        // Detalhe do CMS traz o tamanho do roster e dos vínculos de produto.
        $model->loadCount(['clientes', 'produtos']);

        return $model;
    }

    /**
     * Override do destroy genérico: excluir Segmento com Produto vinculado
     * tornaria o produto aberto (vazamento silencioso), então bloqueia com 409.
     * Não reaproveita ApiController@destroy porque lá o try/catch rebaixaria o
     * abort(409) para 400. Excluir com só Clientes no roster é permitido.
     */
    public function destroy($id)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        abort_if(
            $segmento->produtos()->exists(),
            409,
            'Segmento com produtos vinculados não pode ser excluído. Desvincule os produtos primeiro.'
        );
        // Categoria exclusiva também: apagar o segmento deixaria o nó (e os produtos que entrarem nele) sem dono (#115).
        abort_if(
            $segmento->categorias()->exists(),
            409,
            'Segmento com categorias exclusivas não pode ser excluído. Libere as categorias primeiro.'
        );
        abort_if(
            Recomendacao::where('segmento_id', $segmento->id)->exists(),
            409,
            'Segmento com recomendações vinculadas não pode ser excluído. Tire o segmento das recomendações primeiro.'
        );
        abort_if(
            Brinde::where('segmento_id', $segmento->id)->exists(),
            409,
            'Segmento com brindes vinculados não pode ser excluído. Tire o segmento dos brindes primeiro.'
        );

        $segmento->delete();

        return response()->json(['message' => 'Registro removido com sucesso']);
    }

    // -----------------------------------------------------------------------
    // Roster de Clientes (sub-recurso do Segmento)
    // -----------------------------------------------------------------------

    public function clientes($id, Request $request)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        return response()->json($this->paginateRelation($segmento->clientes(), 'usuarios', $request));
    }

    public function addCliente($id, Request $request)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $request->validate([
            'cliente_id' => ['required', 'integer', 'exists:usuarios,id'],
        ]);

        $cliente = Usuario::find($request->integer('cliente_id'));

        // Roster só admite Cliente (tipo_id=2); admin (1) ou Contato (3) → 422.
        abort_unless(
            (int) $cliente->tipo_id === 2,
            422,
            'Apenas clientes podem ser adicionados ao roster do segmento.'
        );

        // Idempotente: readicionar membro existente devolve 200, não conflito.
        $segmento->clientes()->syncWithoutDetaching([$cliente->id]);

        return response()->json(['message' => 'Cliente adicionado ao segmento']);
    }

    public function removeCliente($id, $clienteId)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $segmento->clientes()->detach($clienteId);

        return response()->json(['message' => 'Cliente removido do segmento']);
    }

    // -----------------------------------------------------------------------
    // Vínculo de Produtos (lado Segmento; mesmo pivot produto_segmento)
    // -----------------------------------------------------------------------

    public function produtos($id, Request $request, CategoriaArvoreService $arvore)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $pagina = $this->paginateRelation($segmento->produtos(), 'produtos', $request);
        // `origem` + de qual categoria vem o herdado: o CMS tira a lixeira e mostra "via categoria X" (#115).
        $pagina['records']->each(fn ($produto) => $produto->setAttribute('origem', $produto->pivot->origem)
            ->setAttribute('via_categoria', $produto->pivot->origem === 'categoria' ? $arvore->noQueVincula($segmento, $produto->id)?->title : null));

        return response()->json($pagina);
    }

    public function addProduto($id, Request $request)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $request->validate([
            'produto_id' => ['required', 'integer', 'exists:produtos,id'],
        ]);

        $segmento->produtos()->syncWithoutDetaching([$request->integer('produto_id')]);

        return response()->json(['message' => 'Produto vinculado ao segmento']);
    }

    /**
     * Nós inteiros exclusivos deste segmento (#181; qualquer grupo, ADR 0022), com a contagem de produtos
     * da subárvore.
     */
    public function categorias($id, CategoriaArvoreService $arvore)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        return response()->json(
            $segmento->categorias()->orderBy('title')->get()
                ->map(fn ($categoria) => [
                    'id' => $categoria->id,
                    'title' => $categoria->title,
                    'grupo' => $categoria->grupo,
                    'produtos_count' => $arvore->produtoIdsDoNo($categoria->id)->count(),
                ])
        );
    }

    /**
     * Torna o nó inteiro exclusivo do Segmento (#181, ADR 0022): vale para todos os descendentes e liga os produtos
     * dele. O gate segue por produto (ADR 0015); o vínculo do nó faz o produto que entrar nele (ou em qualquer
     * descendente) depois herdar o segmento, e perdê-lo ao sair (ProdutosController).
     */
    public function addCategoria($id, Request $request, CategoriaArvoreService $arvore)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $request->validate([
            'categoria_id' => ['required', 'integer', Rule::exists('categorias', 'id')->whereNull('deleted_at')],
        ]);

        $categoriaId = $request->integer('categoria_id');
        $total = $arvore->produtoIdsDoNo($categoriaId)->count();
        $novos = $arvore->vincularSegmento($segmento, $categoriaId);
        $jaEstavam = $total - $novos;
        $plural = fn (int $n, string $um, string $varios) => $n === 1 ? "1 {$um}" : "{$n} {$varios}";

        $message = match (true) {
            $total === 0 => 'Categoria vinculada. Ela ainda não tem produtos; os que forem cadastrados nela já nascem exclusivos.',
            $novos === 0 => 'Categoria vinculada. '.$plural($total, 'produto dela já estava', 'produtos dela já estavam').' neste segmento.',
            $jaEstavam === 0 => 'Categoria vinculada: '.$plural($novos, 'produto agora é exclusivo', 'produtos agora são exclusivos').' deste segmento.',
            default => 'Categoria vinculada: '.$plural($novos, 'produto vinculado', 'produtos vinculados').'; '.$plural($jaEstavam, 'já estava', 'já estavam').'.',
        };

        return response()->json(['message' => $message, 'vinculados' => $novos, 'total' => $total]);
    }

    /**
     * Desfaz o vínculo do nó: ele deixa de ser exclusivo e os produtos dele saem deste segmento (voltam a ser
     * abertos, se não tiverem outro segmento), exceto os cobertos por outro nó do mesmo segmento ou vinculados à mão.
     */
    public function removeCategoria($id, $categoriaId, CategoriaArvoreService $arvore)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        $arvore->desvincularSegmento($segmento, (int) $categoriaId);

        return response()->json(['message' => 'Categoria desvinculada: os produtos dela saíram deste segmento']);
    }

    public function removeProduto($id, $produtoId, CategoriaArvoreService $arvore)
    {
        $segmento = Segmento::find($id);

        abort_if(! $segmento, 404);

        // Vínculo herdado de nó exclusivo não sai por aqui (#115): tirar a linha deixaria o produto aberto.
        $categoria = $arvore->noQueVincula($segmento, (int) $produtoId);
        abort_if(
            $categoria !== null,
            409,
            "O vínculo vem da categoria {$categoria?->title}; desvincule pela categoria."
        );

        $segmento->produtos()->detach($produtoId);
        if ($produto = Produto::find($produtoId)) {
            $arvore->sincronizarSegmentos($produto);
        }

        return response()->json(['message' => 'Produto desvinculado do segmento']);
    }

    /**
     * Paginação simples de uma relação belongsToMany no formato de tabela do
     * CMS ({records, page_count, total_items}), consistente com ApiController@table.
     */
    private function paginateRelation($relation, string $relatedTable, Request $request): array
    {
        $offset = (int) $request->get('offset', 0);
        $limit = (int) $request->get('limit', 10);

        $total = $relation->count();
        $records = $relation
            ->orderByDesc("$relatedTable.id")
            ->offset($offset)
            ->limit($limit)
            ->get();

        return [
            'records' => $records,
            'page_count' => (int) max(ceil($total / max($limit, 1)), 1),
            'total_items' => $total,
        ];
    }
}
