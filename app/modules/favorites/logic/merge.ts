/**
 * Merge no login e reset no logout (ADR 0006).
 *
 * - `useFavoritesMerge`: no sucesso de qualquer sessão, envia o buffer do
 *   convidado de uma vez p/ `POST /api/favoritos/sincronizacoes` (união idempotente
 *   no servidor) e **zera o buffer**. Buffer vazio = no-op (sem round-trip).
 * - `useFavoritesReset`: no logout, o buffer **recomeça vazio** e a lista do
 *   Cliente sai do cache — nada do servidor vaza p/ a próxima sessão guest.
 */
import { useCallback } from 'react';
import { useQueryClient } from '@tanstack/react-query';

import { clearFavoritesValue, readFavorites } from '@/lib/favoritesStorage';
import { favoritesKeys } from '@/modules/favorites/queries/favoritesKeys';
import { syncFavoritos } from '@/modules/favorites/services/favoritos';

export function useFavoritesMerge() {
  const queryClient = useQueryClient();

  return useCallback(async () => {
    const buffer = await readFavorites();
    if (buffer.length > 0) {
      await syncFavoritos(buffer);
    }
    await clearFavoritesValue();
    queryClient.setQueryData<number[]>(favoritesKeys.guest, []);
    await queryClient.invalidateQueries({ queryKey: favoritesKeys.server });
  }, [queryClient]);
}

export function useFavoritesReset() {
  const queryClient = useQueryClient();

  return useCallback(async () => {
    await clearFavoritesValue();
    queryClient.setQueryData<number[]>(favoritesKeys.guest, []);
    queryClient.removeQueries({ queryKey: favoritesKeys.server });
  }, [queryClient]);
}
