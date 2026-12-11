<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CarrinhoCupomRequest;
use App\Models\Carrinho;
use App\Services\CartReconciler;
use App\Services\Cupom\CupomResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CarrinhoCuponsController extends Controller
{
    public function __construct(
        private CartReconciler $reconciler,
        private CupomResolver $resolver,
    ) {
    }

    /**
     * POST /api/carrinhos/cupons — aplica (e valida) um cupom no carrinho aberto do
     * Cliente. Um por carrinho: aplicar outro substitui. 422 (code do CupomResolver)
     * se inválido. Ver ADR 0010.
     */
    public function store(CarrinhoCupomRequest $request): JsonResponse
    {
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);
        $subtotal = $this->reconciler->view($carrinho)['totais']['subtotal'];

        $resolved = $this->resolver->resolve($request->validated()['codigo'], $subtotal, $request->user());

        $carrinho->update([
            'cupom_codigo' => $resolved->cupom->codigo,
            'cupom_id' => $resolved->cupom->id,
        ]);

        return response()->json($this->reconciler->view($carrinho));
    }

    /**
     * DELETE /api/carrinhos/cupons — remove o cupom aplicado (idempotente).
     */
    public function destroy(Request $request): JsonResponse
    {
        $carrinho = Carrinho::resolverAbertoPara($request->user()->id);
        $carrinho->update(['cupom_codigo' => null, 'cupom_id' => null]);

        return response()->json($this->reconciler->view($carrinho));
    }
}
