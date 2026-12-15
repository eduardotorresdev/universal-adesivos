import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';

import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { getCatalogProdutos } from '@/modules/catalog/services/produtos';
import type { ProdutosParams } from '@/types/catalog';

/**
 * Query paginada de produtos do catálogo. Keyed pelos `params` da seleção, então
 * mudar categoria/ordenação/filtros refetcha. `keepPreviousData` mantém a grade
 * anterior visível enquanto a nova carrega (sem flash do skeleton).
 */
export function useCatalogProdutosQuery(params: ProdutosParams) {
  return useInfiniteQuery({
    queryKey: catalogKeys.produtos(params),
    queryFn: ({ pageParam }) => getCatalogProdutos({ ...params, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
    placeholderData: keepPreviousData,
  });
}
