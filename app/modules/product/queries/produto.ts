import { useQuery, useQueryClient } from '@tanstack/react-query';

import { findProdutoInCache } from '@/lib/findProdutoInCache';
import { productKeys } from '@/modules/product/queries/productKeys';
import { getProductDetail } from '@/modules/product/services/produto';

/**
 * Query do detalhe de produto — um recurso por `id` (`useQuery`, não paginada como
 * catálogo/busca). `enabled` deixa a logic gatekeepar o disparo: id inválido (NaN)
 * não bate na API. 404/erro de rede caem em `isError` (o interceptor em
 * `services/api.ts` rejeita ambos como `Error`).
 *
 * Seed do cache: se o produto já foi carregado na grade do catálogo/busca, usa-o
 * como `initialData` — a interna renderiza na hora, sem skeleton. `initialDataUpdatedAt: 0`
 * marca o seed como stale para revalidar em background (não fica preso a cache velho).
 * Deep-link frio (sem cache) → `initialData` undefined → fetch + skeleton normais.
 */
export function useProductDetailQuery(id: number, enabled: boolean) {
  const queryClient = useQueryClient();
  return useQuery({
    queryKey: productKeys.detail(id),
    queryFn: () => getProductDetail(id),
    enabled,
    initialData: () => findProdutoInCache(queryClient, id),
    initialDataUpdatedAt: 0,
  });
}
