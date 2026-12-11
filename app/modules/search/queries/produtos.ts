import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';

import { searchKeys } from '@/modules/search/queries/searchKeys';
import { getSearchProdutos } from '@/modules/search/services/produtos';
import type { ProdutosParams } from '@/types/catalog';

/**
 * Query paginada dos resultados de busca. Mesmo padrão de `useInfiniteQuery` do
 * catálogo (`modules/catalog/queries/produtos.ts`): keyed pelos `params`, página
 * a página via `meta.current_page`/`meta.last_page`. `enabled` deixa a logic
 * gatekeepar o disparo (só roda com termo válido — mín. 3 chars), evitando bater
 * na API enquanto o usuário digita 1-2 chars.
 */
export function useSearchProdutosQuery(params: ProdutosParams, enabled: boolean) {
  return useInfiniteQuery({
    queryKey: searchKeys.produtos(params),
    queryFn: ({ pageParam }) => getSearchProdutos({ ...params, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
    placeholderData: keepPreviousData,
    enabled,
  });
}
