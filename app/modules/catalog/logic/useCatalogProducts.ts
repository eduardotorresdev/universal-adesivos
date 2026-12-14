import { useCallback, useMemo, useState } from 'react';

import type { Product } from '@/mocks';
import {
  buildProdutosParams,
  mapProdutoToProduct,
  SORT_PADRAO,
} from '@/modules/catalog/logic/params';
import { useArvoreQuery } from '@/modules/catalog/queries/arvore';
import { listagemDe } from '@/modules/catalog/logic/arvore';
import { useCatalogProdutosQuery } from '@/modules/catalog/queries/produtos';
import type { ArvoreTipo, FiltrosPreviewParams } from '@/types/catalog';

/**
 * Logic do catálogo: a regra de negócio da listagem.
 *
 * É dona da seleção comprometida (ordenação / filtros), monta o
 * `ProdutosParams`, chama a query e cospe dados PRONTOS (forma da view) para o
 * presenter. Não renderiza nada e não conhece componentes.
 */
export type CatalogProducts = {
  products: Product[];
  count: number;
  isLoading: boolean;
  /** Listagem falhou (ex.: nó que sumiu da árvore em cache → 404) e não há produtos a mostrar. */
  isError: boolean;
  retry: () => void;
  sortLabel: string;
  setSortLabel: (s: string) => void;
  filtros: Record<string, string[]>;
  applyFiltros: (next: Record<string, string[]>) => void;
  filterCount: number;
  /** Params da seleção comprometida SEM filtros — base p/ o preview do drawer. */
  buildPreviewParams: () => FiltrosPreviewParams;
  loadMore: () => void;
  /** Árvore Tipo › Marca › Modelo; `null` = servidor sem a árvore (catálogo por filtros). */
  arvore: ArvoreTipo[] | null;
};

export function useCatalogProducts(): CatalogProducts {
  const [sortLabel, setSortLabel] = useState(SORT_PADRAO);
  const [filtros, setFiltros] = useState<Record<string, string[]>>({});

  const params = useMemo(
    () => buildProdutosParams({ sortLabel, filtros }),
    [sortLabel, filtros],
  );

  const arvore = useArvoreQuery().data ?? null;
  const listagem = useMemo(
    () => listagemDe(filtros, arvore, { lancamentos: sortLabel === 'Lançamentos' }),
    [filtros, arvore, sortLabel],
  );
  const query = useCatalogProdutosQuery(params, listagem);

  // Achata as páginas e mapeia Produto (API) → Product (view).
  const products = useMemo(
    () => query.data?.pages.flatMap((page) => page.data.map(mapProdutoToProduct)) ?? [],
    [query.data],
  );
  const count = query.data?.pages[0]?.meta.total ?? 0;
  const filterCount = useMemo(
    () => Object.values(filtros).reduce((acc, opcoes) => acc + opcoes.length, 0),
    [filtros],
  );

  const buildPreviewParams = useCallback((): FiltrosPreviewParams => {
    const { filtros: _filtros, perPage: _perPage, ...rest } = params;
    return rest;
  }, [params]);

  return {
    products,
    count,
    isLoading: query.isPending,
    isError: query.isError,
    retry: () => void query.refetch(),
    sortLabel,
    setSortLabel,
    filtros,
    applyFiltros: setFiltros,
    filterCount,
    buildPreviewParams,
    arvore,
    loadMore: () => {
      if (query.hasNextPage && !query.isFetchingNextPage) query.fetchNextPage();
    },
  };
}
