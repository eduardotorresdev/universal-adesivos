import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';

import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import type { Listagem } from '@/modules/catalog/logic/arvore';
import { getCatalogProdutos, getProdutosDoNo } from '@/modules/catalog/services/produtos';
import type { ProdutosParams } from '@/types/catalog';

/**
 * Query paginada de produtos do catálogo. Keyed pelos `params` da seleção, então
 * mudar categoria/ordenação/filtros refetcha. `keepPreviousData` mantém a grade
 * anterior visível enquanto a nova carrega (sem flash do skeleton).
 */
export function useCatalogProdutosQuery(params: ProdutosParams, listagem: Listagem = { kind: 'filtros' }) {
  return useInfiniteQuery({
    queryKey: listagem.kind === 'no' ? catalogKeys.produtosDoNo(listagem.id, listagem.tipoId, params.sort) : catalogKeys.produtos(params),
    queryFn: ({ pageParam }) =>
      listagem.kind === 'no'
        ? getProdutosDoNo(listagem.id, { tipoId: listagem.tipoId, page: pageParam, perPage: params.perPage, sort: params.sort })
        : getCatalogProdutos({ ...params, page: pageParam }),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
    placeholderData: keepPreviousData,
  });
}
