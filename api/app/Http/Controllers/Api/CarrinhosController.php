<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CarrinhoSyncRequest;
use App\Models\Carrinho;
use App\Models\CarrinhoItem;
use App\Services\CartReconciler;
use App\Services\Cupom\CupomResolver;
use App\Support\Variacoes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CarrinhosController extends Controller
{
    public function __construct(private CartReconciler $reconciler)
    {
    }

    /**
     * GET /api/carrinhos — carrinho aberto do Cliente (dono vem do token, ADR 0008).
     * Cria um aberto vazio se não existir. Visão read-only e reconciliada (ADR 0009).
     */
    public function show(Request $request): JsonResponse
    {
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);

        return response()->json($this->reconciler->view($carrinho, registrarBrindeTelemetria: true));
    }

    /**
     * POST /api/carrinhos/sincronizacoes — merge do buffer do convidado ao logar.
     * Por produto: a qtd/embalagem do payload sobrescreve a do servidor; itens novos
     * entram; itens do servidor fora do payload permanecem (união). Array vazio = no-op.
     * produto_id/embalagem inexistente ou morto é ignorado sem quebrar.
     *
     * Cupom do buffer (guest) sobrescreve o do servidor; a view() ao final revalida
     * sob a identidade logada e descarta se ficou inválido (limite/exige-login,
     * agora com usuario_id) — auto-cura, ver ADR 0010.
     */
    public function sync(CarrinhoSyncRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);
        $itens = $dados['itens'];

        if (! empty($dados['cupom_codigo'])) {
            $carrinho->update([
                'cupom_codigo' => CupomResolver::normalizarCodigo($dados['cupom_codigo']),
                'cupom_id' => null,
            ]);
        }

        if (! empty($itens)) {
            // Gate de exclusividade (ADR 0015): item exclusivo que o Cliente não é
            // (mais) elegível é ignorado no merge do buffer do convidado, como um
            // produto morto/inexistente.
            $produtos = $this->reconciler->liveProdutos(array_column($itens, 'produto_id'), $request->user());

            DB::transaction(function () use ($itens, $produtos, $carrinho) {
                foreach ($itens as $linha) {
                    $produto = $produtos->get($linha['produto_id']);
                    if (! $produto) {
                        continue; // produto inexistente/morto → ignora
                    }

                    $embalagem = $produto->Quantidades->firstWhere('id', $linha['quantidade_produto_id']);
                    if (! $embalagem) {
                        continue; // embalagem inválida p/ esse produto → ignora
                    }

                    $variacoes = Variacoes::normalizar($produto, $linha['variacoes'] ?? null);

                    CarrinhoItem::updateOrCreate(
                        ['carrinho_id' => $carrinho->id, 'produto_id' => $produto->id],
                        [
                            'quantidade_produto_id' => $embalagem->id,
                            'quantidade' => $variacoes ? Variacoes::total($variacoes) : $linha['quantidade'],
                            'variacoes' => $variacoes,
                            'quantidade_embalagem' => $embalagem->quantidade,
                            'quantidade_tipo_id' => $embalagem->quantidade_tipo_id,
                        ],
                    );
                }
            });

            $carrinho->touch();
        }

        $this->reconciler->persist($carrinho);
        $carrinho->refresh();

        return response()->json($this->reconciler->view($carrinho));
    }
}
