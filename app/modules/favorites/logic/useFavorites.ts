/**
 * Logic do Favorito — abstrai as **duas fontes** atrás de uma API única para os
 * corações (home + detalhe). Convidado lê/escreve o **buffer local**; logado
 * lê/escreve o **servidor** (fonte da verdade) com update otimista. O presenter
 * nunca sabe de onde vêm os dados. Ver `docs/adr/0006-favoritos-buffer-convidado-merge-no-login.md`.
 */
import { useCallback, useMemo } from 'react';
import { useQueryClient } from '@tanstack/react-query';

import { writeFavorites } from '@/lib/favoritesStorage';
import { useAuth } from '@/providers/AuthProvider';
import { favoritesKeys } from '@/modules/favorites/queries/favoritesKeys';
import {
  useAddFavorito,
  useFavoritosServerQuery,
  useGuestBufferQuery,
  useRemoveFavorito,
} from '@/modules/favorites/queries/favoritos';

export type FavoritesLogic = {
  /** Ids favoritados na fonte ativa (servidor se logado, buffer se convidado). */
  ids: number[];
  isFavorite: (produtoId: number) => boolean;
  toggle: (produtoId: number) => void;
};

export function useFavorites(): FavoritesLogic {
  const { isAuthenticated } = useAuth();
  const queryClient = useQueryClient();

  const serverQuery = useFavoritosServerQuery(isAuthenticated);
  const guestQuery = useGuestBufferQuery();
  const addMutation = useAddFavorito();
  const removeMutation = useRemoveFavorito();

  const ids = useMemo<number[]>(() => {
    if (isAuthenticated) return (serverQuery.data ?? []).map((p) => p.id);
    return guestQuery.data ?? [];
  }, [isAuthenticated, serverQuery.data, guestQuery.data]);

  const isFavorite = useCallback((produtoId: number) => ids.includes(produtoId), [ids]);

  const toggle = useCallback(
    (produtoId: number) => {
      const favorited = ids.includes(produtoId);

      if (isAuthenticated) {
        if (favorited) removeMutation.mutate(produtoId);
        else addMutation.mutate(produtoId);
        return;
      }

      // Convidado: união/remoção idempotente no buffer local + persistência.
      const next = favorited
        ? ids.filter((id) => id !== produtoId)
        : [produtoId, ...ids];
      queryClient.setQueryData<number[]>(favoritesKeys.guest, next);
      writeFavorites(next).catch(() => {});
    },
    [ids, isAuthenticated, addMutation, removeMutation, queryClient],
  );

  return { ids, isFavorite, toggle };
}
