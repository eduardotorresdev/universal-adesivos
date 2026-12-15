import { useCallback, useMemo, useState } from 'react';

import type { Product } from '@/mocks';
import {
  buildProdutosParams,
  mapProdutoToProduct,
  SORT_PADRAO,
} from '@/modules/catalog/logic/params';
import { useBarraQuery } from '@/modules/catalog/queries/barra';
import { contarFiltrosDoDrawer, escolherNaBarra } from '@/modules/catalog/logic/barra';
import { useCatalogProdutosQuery } from '@/modules/catalog/queries/produtos';
import type { Barra, FiltrosPreviewParams } from '@/types/catalog';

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
  /** Barra Marca › Modelo › Ano da listagem atual; `null` = carregando ou servidor sem a barra. */
  barra: Barra | null;
  /** Botão Filtros: some dentro de um tipo sem cilindrada, cor, acabamento nem tema (fora de um tipo, fica). */
  temFiltros: boolean;
  /** Toque numa aba da barra (`null` = "Todas/Todos"): troca o nível e limpa os de baixo. */
  escolherNaBarra: (faceta: string, slug: string | null) => void;
};

export function useCatalogProducts(): CatalogProducts {
  const [sortLabel, setSortLabel] = useState(SORT_PADRAO);
  const [filtros, setFiltros] = useState<Record<string, string[]>>({});

  const params = useMemo(
    () => buildProdutosParams({ sortLabel, filtros }),
    [sortLabel, filtros],
  );

  const query = useCatalogProdutosQuery(params);

  // Achata as páginas e mapeia Produto (API) → Product (view).
  const products = useMemo(
    () => query.data?.pages.flatMap((page) => page.data.map(mapProdutoToProduct)) ?? [],
    [query.data],
  );
  const count = query.data?.pages[0]?.meta.total ?? 0;
  // Marca, modelo e ano estão na barra: não contam no badge do Filtros.
  const filterCount = useMemo(() => contarFiltrosDoDrawer(filtros), [filtros]);

  const buildPreviewParams = useCallback((): FiltrosPreviewParams => {
    const { filtros: _filtros, perPage: _perPage, ...rest } = params;
    return rest;
  }, [params]);

  // Barra em toda listagem (um tipo, "Todos tipos" ou vários): o filtro por moto fica sempre nela, nunca no drawer.
  // Conta sobre a mesma base da listagem.
  const { filtros: _f, perPage: _p, sort: _s, ...base } = params;
  const barra = useBarraQuery({ ...base, filtros }).data ?? null;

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
    barra,
    temFiltros: barra?.filtros_extras ?? true,
    escolherNaBarra: (faceta: string, slug: string | null) => setFiltros((f) => escolherNaBarra(f, faceta, slug)),
    loadMore: () => {
      if (query.hasNextPage && !query.isFetchingNextPage) query.fetchNextPage();
    },
  };
}
