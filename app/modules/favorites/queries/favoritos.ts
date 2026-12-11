/**
 * Camada React Query dos favoritos.
 *
 * Duas fontes (ADR 0006): `server` (lista do Cliente, fonte da verdade quando
 * logado) e `guest` (buffer local de ids do convidado). As mutations do servidor
 * fazem **update otimista** no cache `server` — o coração reage na hora e a aba
 * adiciona/remove sem esperar o round-trip.
 */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { findProdutoInCache } from '@/lib/findProdutoInCache';
import { readFavorites } from '@/lib/favoritesStorage';
import { addFavorito, getFavoritos, removeFavorito } from '@/modules/favorites/services/favoritos';
import { favoritesKeys } from '@/modules/favorites/queries/favoritesKeys';
import type { Produto } from '@/types/catalog';

/** Lista do Cliente. `enabled` = só dispara quando há sessão (senão 401). */
export function useFavoritosServerQuery(enabled: boolean) {
  return useQuery({
    queryKey: favoritesKeys.server,
    queryFn: getFavoritos,
    enabled,
  });
}

/**
 * Buffer local de ids do convidado, hidratado do AsyncStorage. O storage é a
 * fonte da verdade, então `staleTime: 0` força reler no mount (inclusive na
 * abertura fria) — sem isso o `staleTime` global de 30s deixaria o buffer
 * persistido invisível após reabrir o app. Sem `initialData` p/ não mascarar a
 * leitura como dado fresco.
 */
export function useGuestBufferQuery() {
  return useQuery({
    queryKey: favoritesKeys.guest,
    queryFn: readFavorites,
    staleTime: 0,
  });
}

/**
 * Add otimista: prepende o Produto (buscado no cache de catálogo/busca) na lista
 * do servidor. Se não estiver no cache, o otimismo é só a revalidação no settle.
 */
export function useAddFavorito() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: addFavorito,
    onMutate: async (produtoId: number) => {
      await queryClient.cancelQueries({ queryKey: favoritesKeys.server });
      const previous = queryClient.getQueryData<Produto[]>(favoritesKeys.server);
      const produto = findProdutoInCache(queryClient, produtoId);
      if (produto) {
        queryClient.setQueryData<Produto[]>(favoritesKeys.server, (old) => {
          const list = old ?? [];
          return list.some((p) => p.id === produtoId) ? list : [produto, ...list];
        });
      }
      return { previous };
    },
    onError: (_err, _id, context) => {
      if (context?.previous) queryClient.setQueryData(favoritesKeys.server, context.previous);
    },
    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: favoritesKeys.server });
    },
  });
}

/** Remove otimista: tira o produto da lista (coração apaga + sai da aba na hora). */
export function useRemoveFavorito() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: removeFavorito,
    onMutate: async (produtoId: number) => {
      await queryClient.cancelQueries({ queryKey: favoritesKeys.server });
      const previous = queryClient.getQueryData<Produto[]>(favoritesKeys.server);
      queryClient.setQueryData<Produto[]>(favoritesKeys.server, (old) =>
        (old ?? []).filter((p) => p.id !== produtoId),
      );
      return { previous };
    },
    onError: (_err, _id, context) => {
      if (context?.previous) queryClient.setQueryData(favoritesKeys.server, context.previous);
    },
    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: favoritesKeys.server });
    },
  });
}
