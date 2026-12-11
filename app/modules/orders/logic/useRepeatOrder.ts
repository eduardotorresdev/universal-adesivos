/**
 * Orquestra "repetir pedido" (#77): busca cada produto atual por `original_id`
 * (D4), monta o plano (`buildRepeatCartPlan`) e escreve no carrinho.
 *
 * Não chama `useCart()`/navegação diretamente — segue o padrão do repo
 * (ex.: `useCheckout`), recebendo as ações de carrinho como parâmetro e
 * devolvendo um resultado para o presenter decidir navegação/aviso.
 */
import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';

import type { ReplaceCartLine } from '@/modules/cart';
import { getProductDetail } from '@/modules/product/services/produto';
import { productKeys } from '@/modules/product/queries/productKeys';
import type { Produto } from '@/types/catalog';
import type { ApiPedidoDetalhe } from '../types';
import { buildRepeatCartPlan, planRepeatFetches } from './buildRepeatCartPlan';

export type RepeatCartActions = {
  clear: () => Promise<void>;
  replaceAll: (lines: ReplaceCartLine[]) => Promise<void>;
};

export type RepeatOrderResult =
  | { ok: true; skippedCount: number; changedProductIds: number[] }
  | { ok: false };

export function useRepeatOrder() {
  const queryClient = useQueryClient();
  const [isRepeating, setIsRepeating] = useState(false);

  async function repeat(detalhe: ApiPedidoDetalhe, cart: RepeatCartActions): Promise<RepeatOrderResult> {
    setIsRepeating(true);
    try {
      const { targets, skippedNoProduct } = planRepeatFetches(detalhe.produtos);

      const resolved = await Promise.all(
        targets.map(async (t) => {
          try {
            const produto = await queryClient.fetchQuery<Produto>({
              queryKey: productKeys.detail(t.produtoId),
              queryFn: () => getProductDetail(t.produtoId),
            });
            return { item: t.item, produto };
          } catch {
            return { item: t.item, produto: null }; // 404/erro → tratado como sumido
          }
        }),
      );

      const { lines, skipped } = buildRepeatCartPlan(resolved);
      const skippedCount = skipped.length + skippedNoProduct.length;

      // D2: nada sobrou → não navega, presenter avisa e fica.
      if (lines.length === 0) {
        return { ok: false };
      }

      // D1: replace — limpa e escreve todas as linhas em 1 request em lote
      // (bem mais rápido que N `add()` sequenciais para pedidos grandes).
      await cart.clear();
      await cart.replaceAll(
        lines.map((l) => ({
          product: l.product,
          quantidade_produto_id: l.quantidade_produto_id,
          quantidade: l.quantidade,
          ...(l.variacoes?.length ? { variacoes: l.variacoes } : {}),
        })),
      );

      const changedProductIds = lines.filter((l) => l.changedPkg).map((l) => l.product.id);
      return { ok: true, skippedCount, changedProductIds };
    } finally {
      setIsRepeating(false);
    }
  }

  return { repeat, isRepeating };
}
