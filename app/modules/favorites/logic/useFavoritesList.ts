/**
 * Logic da aba Favoritos — resolve a fonte ativa em `Product[]` (forma da view,
 * p/ `FavRow`) com loading/empty reais. Logado: mapeia os `Produto[]` da lista do
 * servidor. Convidado: o buffer só tem ids, então busca cada `Produto` por id
 * (reusa `getProduto` + cache `queryKeys.produto`, mesma serialização do catálogo)
 * e mapeia. Mantém a ordem da fonte (mais recentes primeiro).
 */
import { useMemo } from 'react';
import { useQueries } from '@tanstack/react-query';

import { mapProdutoToProduct } from '@/lib/produtoMapper';
import { queryKeys } from '@/lib/queryKeys';
import type { Product } from '@/mocks';
import { useAuth } from '@/providers/AuthProvider';
import {
  useFavoritosServerQuery,
  useGuestBufferQuery,
} from '@/modules/favorites/queries/favoritos';
import { getProduto } from '@/services/catalog';

export type FavoritesListLogic = {
  products: Product[];
  isLoading: boolean;
  isEmpty: boolean;
};

export function useFavoritesList(): FavoritesListLogic {
  const { isAuthenticated } = useAuth();

  const serverQuery = useFavoritosServerQuery(isAuthenticated);
  const guestQuery = useGuestBufferQuery();
  const guestIds = guestQuery.data ?? [];

  // Convidado: uma query por id favoritado (cache quente da navegação evita refetch).
  const guestProductQueries = useQueries({
    queries: isAuthenticated
      ? []
      : guestIds.map((id) => ({
          queryKey: queryKeys.produto(id),
          queryFn: () => getProduto(id),
        })),
  });

  const products = useMemo<Product[]>(() => {
    if (isAuthenticated) {
      return (serverQuery.data ?? []).map(mapProdutoToProduct);
    }
    return guestProductQueries
      .map((q) => q.data)
      .filter((p): p is NonNullable<typeof p> => !!p)
      .map(mapProdutoToProduct);
  }, [isAuthenticated, serverQuery.data, guestProductQueries]);

  const isLoading = isAuthenticated
    ? serverQuery.isPending
    : // Buffer ainda hidratando, ou já tem ids e os produtos estão carregando.
      guestQuery.isPending || (guestIds.length > 0 && guestProductQueries.some((q) => q.isPending));

  return {
    products,
    isLoading,
    isEmpty: !isLoading && products.length === 0,
  };
}
