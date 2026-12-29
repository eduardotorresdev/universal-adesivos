<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CarrinhoItemStoreRequest;
use App\Http\Requests\Api\CarrinhoItemUpdateRequest;
use App\Models\Carrinho;
use App\Models\CarrinhoItem;
use App\Models\Produto;
use App\Models\Usuario;
use App\Services\CartReconciler;
use App\Services\Recomendacao\RecomendacaoService;
use App\Support\CatalogoIos;
use App\Support\Variacoes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CarrinhoItensController extends Controller
{
    public function __construct(private CartReconciler $reconciler, private RecomendacaoService $recomendacoes)
    {
    }

    /**
     * POST /api/carrinhos/itens — upsert da linha por produto (idempotente: produto
     * já no carrinho → atualiza embalagem/qtd, não duplica).
     */
    public function store(CarrinhoItemStoreRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);

        $produto = $this->produtoVivo((int) $dados['produto_id'], $request->user());
        $embalagem = $produto?->Quantidades->firstWhere('id', (int) $dados['quantidade_produto_id']);
        abort_if(! $embalagem, 422, 'Embalagem indisponível para este produto.');

        // Variações (#180): com detalhamento válido, a quantidade da linha é a soma dele.
        $variacoes = Variacoes::normalizar($produto, $dados['variacoes'] ?? null);

        CarrinhoItem::updateOrCreate(
            ['carrinho_id' => $carrinho->id, 'produto_id' => $produto->id],
            [
                'quantidade_produto_id' => $embalagem->id,
                'quantidade' => $variacoes ? Variacoes::total($variacoes) : (int) $dados['quantidade'],
                'variacoes' => $variacoes,
                'quantidade_embalagem' => $embalagem->quantidade,
                'quantidade_tipo_id' => $embalagem->quantidade_tipo_id,
            ],
        );

        $this->recomendacoes->registrarConversaoSeServida($produto->id, $request->user(), null, $carrinho->id);

        return $this->respondCart($carrinho);
    }

    /**
     * PATCH /api/carrinhos/itens/{produto_id} — muda quantidade e/ou troca a embalagem.
     */
    public function update($produtoId, CarrinhoItemUpdateRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);

        $item = $carrinho->Itens()->where('produto_id', $produtoId)->first();
        abort_if(! $item, 404);

        $update = [];
        if (array_key_exists('variacoes', $dados)) {
            // Detalhamento novo manda na quantidade; vazio/inválido zera o detalhamento.
            $variacoes = Variacoes::normalizar(
                $this->produtoVivo((int) $item->produto_id, $request->user()),
                $dados['variacoes'],
            );
            $update['variacoes'] = $variacoes;
            if ($variacoes) {
                $update['quantidade'] = Variacoes::total($variacoes);
            } elseif (array_key_exists('quantidade', $dados)) {
                $update['quantidade'] = (int) $dados['quantidade'];
            }
        } elseif (array_key_exists('quantidade', $dados)) {
            // Cliente antigo (sem grade) mudou só o total: o detalhamento deixa de
            // bater com a quantidade, então sai — melhor "sem variação informada"
            // do que um detalhamento errado no pedido.
            $update['quantidade'] = (int) $dados['quantidade'];
            if ($item->variacoes && $update['quantidade'] !== Variacoes::total($item->variacoes)) {
                $update['variacoes'] = null;
            }
        }
        if (array_key_exists('quantidade_produto_id', $dados)) {
            $produto = $this->produtoVivo((int) $item->produto_id, $request->user());
            $embalagem = $produto?->Quantidades->firstWhere('id', (int) $dados['quantidade_produto_id']);
            abort_if(! $embalagem, 422, 'Embalagem indisponível para este produto.');

            $update['quantidade_produto_id'] = $embalagem->id;
            $update['quantidade_embalagem'] = $embalagem->quantidade;
            $update['quantidade_tipo_id'] = $embalagem->quantidade_tipo_id;
        }

        if (! empty($update)) {
            $item->update($update);
        }

        return $this->respondCart($carrinho);
    }

    /**
     * DELETE /api/carrinhos/itens/{produto_id} — remove a linha (idempotente).
     */
    public function destroy($produtoId, Request $request): JsonResponse
    {
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);
        $carrinho->Itens()->where('produto_id', $produtoId)->delete();

        return $this->respondCart($carrinho);
    }

    /**
     * DELETE /api/carrinhos/itens — limpa o carrinho (esvazia, mantém aberto).
     */
    public function clear(Request $request): JsonResponse
    {
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);
        // No app do iPhone, "limpar" não apaga o que a pessoa não está vendo.
        $ocultos = CatalogoIos::ocultosEntre($carrinho->Itens()->pluck('produto_id'));
        $carrinho->Itens()->whereNotIn('produto_id', $ocultos)->delete();

        return $this->respondCart($carrinho);
    }

    private function produtoVivo(int $id, ?Usuario $cliente): ?Produto
    {
        return $this->reconciler->liveProdutos([$id], $cliente)->get($id);
    }

    private function respondCart(Carrinho $carrinho): JsonResponse
    {
        $carrinho->touch();
        $this->reconciler->persist($carrinho);
        $carrinho->refresh();

        return response()->json($this->reconciler->view($carrinho));
    }
}
