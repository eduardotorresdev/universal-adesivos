<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\PedidoProdutoUpdateRequest;
use App\Http\Requests\PedidoProdutoRequest;
use App\Models\Foto;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Models\QuantidadeProduto;
use App\Support\Variacoes;

class PedidoProdutosController extends ApiController
{
    public function __construct()
    {
        $this->model = new PedidoProduto();
        $this->relations = ['Categoria', 'Quantidades'];
        $this->where = ['pedido_id', request()->route('id')];
        $this->searchableColumns = ['title'];
        $this->appends = ['Pedido.valor'];
    }

    public function create($id, PedidoProdutoRequest $request)
    {
        $pedido = Pedido::find($id);
        $dados = $request->validated();
        $produto = Produto::find($dados['produto_id']);

        $pedidoProduto = PedidoProduto::where('pedido_id', $id)
            ->where('title', $produto->title)
            ->first();

        if ($pedidoProduto) {
            $pedidoProduto->quantidade = $pedidoProduto->quantidade + 1;
            $pedidoProduto->save();

            return response()->json([
                'message' => 'Produto atualizado com sucesso',
            ]);
        }

        $quantidade = $dados['quantidade'];
        $quantidade_produto_id = $dados['quantidade_produto_id'];

        abort_if(! $pedido || ! $produto, 404);

        $pedidoProduto = PedidoProduto::create([
            'original_id' => $produto->id,
            'codigo' => $produto->codigo,
            'title' => $produto->title,
            'categoria_id' => $produto->categoria_id,
            'quantidade' => $quantidade,
            // Variante única (cor): o item leva o snapshot, como o pedido feito pelo app.
            'variacoes' => Variacoes::comSnapshotDaVariante($produto, null, (int) $quantidade),
            'pedido_id' => $pedido->id,
        ]);

        $fotoProduto = Foto::find($produto->fotos[0]->id);

        if ($fotoProduto) {
            $pedidoProduto->fotos()->create([
                'hash' => $fotoProduto->hash,
                'path' => $fotoProduto->path,
                'thumb_path' => $fotoProduto->thumb_path,
            ]);
        }

        $quantidade = QuantidadeProduto::find($quantidade_produto_id);

        if ($quantidade) {
            $pedidoProduto->quantidades()->create([
                'prev_price' => $quantidade->prev_price,
                'price' => $quantidade->price,
                'quantidade_tipo_id' => $quantidade->quantidade_tipo_id,
                'quantidade' => $quantidade->quantidade,
                'produto_id' => $pedidoProduto->id,
            ]);
        }

        return response()->json([
            'message' => 'Produto adicionado com sucesso',
            'produto' => PedidoProduto::with('Quantidades')->find($pedidoProduto->id),
        ]);
    }

    public function update($id, PedidoProdutoUpdateRequest $request)
    {
        $produto = PedidoProduto::find($id);

        abort_if(! $produto, 404);

        $dados = $request->validated();
        $produto->update($dados);

        return response()->json([
            'message' => 'Quantidade atualizada com sucesso',
        ]);
    }
}
