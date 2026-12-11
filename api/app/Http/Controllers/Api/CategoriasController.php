<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\CategoriaRequest;
use App\Models\Categoria;
use App\Models\Foto;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoriasController extends ApiController
{
    public function __construct()
    {
        $this->model = new Categoria();
        $this->relations = ['Status', 'Parent'];
        $this->searchableColumns = ['title'];
    }

    public $name = 'categorias';

    public $label = 'Categorias';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    protected function beforeShow(Model $model)
    {
        $model->Foto;

        return $model;
    }

    public function index()
    {
        $tipos = Categoria::orderBy('title', 'asc')->get();

        return response()->json($tipos);
    }

    public function store(CategoriaRequest $request)
    {
        $dados = $request->validated();
        $dados['slug'] = Str::slug($dados['title']);
        $dados['ordem'] ??= 0;

        // O slug vira URL do site e interesse do onboarding: título diferente com mesmo slug ("Faixa Adesiva" / "Faixa-adesiva") colide.
        if (Categoria::where('slug', $dados['slug'])->exists()) {
            throw ValidationException::withMessages(['title' => 'Já existe uma categoria com este nome (o endereço seria o mesmo).']);
        }

        $categoria = Categoria::create($dados);

        $foto = Foto::find($dados['foto_id']);

        $categoria->foto()->save($foto);

        return response()->json(['message' => 'Categoria cadastrado com sucesso']);
    }

    public function destroy($id)
    {
        // Árvore completa: um filho de outro grupo também impede apagar o pai (ADR 0022, R7).
        if (Categoria::withoutGlobalScope('grupo')->where('parent_id', $id)->exists()) {
            return response()->json(['message' => 'Esta categoria tem categorias filhas. Mova ou remova as filhas antes de apagá-la.'], 422);
        }

        // R7: nó com produtos ligados não se apaga (senão os produtos somem do catálogo em silêncio).
        $categoria = Categoria::find($id);
        if ($categoria && ($trava = app(CategoriaArvoreService::class)->travaDeExclusao($categoria))) { // inclui a subcategoria da migração
            return response()->json(['message' => $trava], 422);
        }

        return parent::destroy($id);
    }

    public function update($id, CategoriaRequest $request)
    {
        $dados = $request->validated();
        // Slug estável: o site (/categorias/{slug}) e interesses do onboarding apontam para ele.
        $dados['ordem'] ??= 0;

        $categoria = Categoria::find($id);

        if (! $categoria) {
            abort(404);
        }

        // Mover o nó muda o segmento herdado de tudo que está embaixo dele (ADR 0022, decisão 3).
        $arvore = app(CategoriaArvoreService::class);
        $moveu = array_key_exists('parent_id', $dados) && (int) $dados['parent_id'] !== (int) $categoria->parent_id;
        $afetados = $moveu ? $arvore->produtoIdsDoNo($categoria->id)->all() : [];
        $antes = $moveu ? $arvore->nosDosProdutos($afetados) : [];

        $categoria->update($dados);

        foreach ($afetados as $produtoId) {
            $arvore->sincronizarSegmentos(Produto::find($produtoId), $antes[$produtoId]);
        }

        $foto = Foto::find($dados['foto_id']);

        $categoria->foto()->save($foto);

        return response()->json(['message' => 'Categoria atualizada com sucesso']);
    }
}
