/**
 * `useRecommendations` — regra de negócio da Recomendação do carrinho:
 * device_id (guest+logado, sobrevive ao login), busca (query), telemetria de
 * vista com dedupe por cesta (R4) e "adicionar recomendado". A escrita no
 * carrinho é injetada pelo chamador (`addToCart`) para não acoplar este módulo
 * a `modules/cart`.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { getDeviceId } from '@/lib/deviceId';
import { embalagemPadrao } from '@/lib/precoUnitario';
import type { Product } from '@/mocks/products';
import type { AddToCartInput } from '@/modules/cart';
import { useRecommendationsQuery } from '../queries/recommendations';
import { cartSignature } from '../queries/recommendationsKeys';
import { postImpressao } from '../services/recommendations';
import type { RecommendationView } from '../types';

export function useRecommendations(
  produtoIds: number[],
  addToCart: (input: AddToCartInput) => unknown,
  // Produto do brinde já ganho neste carrinho: não se sugere comprar o que vem de graça (#149).
  brindeProdutoId?: number,
) {
  const [deviceId, setDeviceId] = useState<string>();

  useEffect(() => {
    let alive = true;
    getDeviceId().then((id) => {
      if (alive) setDeviceId(id);
    });
    return () => {
      alive = false;
    };
  }, []);

  const query = useRecommendationsQuery(produtoIds, deviceId);

  // Dedupe de vistas é por cesta (janela do carrinho) — reseta quando o
  // carrinho muda, não é global eterno.
  const assinatura = cartSignature(produtoIds);
  const seenRef = useRef<Set<number>>(new Set());
  useEffect(() => {
    seenRef.current = new Set();
  }, [assinatura]);

  const reportView = useCallback(
    (item: RecommendationView) => {
      if (seenRef.current.has(item.recomendacaoId)) return;
      seenRef.current.add(item.recomendacaoId);
      postImpressao({
        recomendacao_id: item.recomendacaoId,
        produto_recomendado_id: item.product.id,
        device_id: deviceId,
      });
    },
    [deviceId],
  );

  const addRecommended = useCallback(
    (product: Product) => {
      const pkg = product.pkgs[embalagemPadrao(product.pkgs)]; // a mais econômica, como no catálogo (#156)
      if (!pkg?.id) return;
      return addToCart({ product, quantidade_produto_id: pkg.id });
    },
    [addToCart],
  );

  const items = useMemo(
    () => (query.data ?? []).filter((item) => item.product.id !== brindeProdutoId),
    [query.data, brindeProdutoId],
  );

  return {
    items,
    isLoading: query.isPending,
    reportView,
    addRecommended,
  };
}
