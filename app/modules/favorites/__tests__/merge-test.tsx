/**
 * Merge no login e reset no logout (ADR 0006). Mergeia o buffer do convidado via
 * `syncFavoritos` e o zera; vazio = no-op. Reset zera o buffer e tira a lista do
 * Cliente do cache. O service é mockado; o cache do React Query é real.
 */
import React from 'react';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook } from '@testing-library/react-native';

import { favoritesKeys } from '@/modules/favorites/queries/favoritesKeys';
import { useFavoritesMerge, useFavoritesReset } from '@/modules/favorites/logic/merge';

const KEY = 'ua:favorites:guest';

const mockSyncFavoritos = jest.fn();
jest.mock('@/modules/favorites/services/favoritos', () => ({
  getFavoritos: jest.fn(),
  addFavorito: jest.fn(),
  removeFavorito: jest.fn(),
  syncFavoritos: (ids: number[]) => mockSyncFavoritos(ids),
}));

let client: QueryClient;
function wrapper({ children }: { children: React.ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(async () => {
  await AsyncStorage.clear();
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  mockSyncFavoritos.mockReset().mockResolvedValue(undefined);
});

describe('useFavoritesMerge', () => {
  it('envia o buffer não-vazio p/ sync e zera o buffer', async () => {
    await AsyncStorage.setItem(KEY, JSON.stringify([1, 2, 3]));

    const { result } = renderHook(() => useFavoritesMerge(), { wrapper });
    await act(async () => {
      await result.current();
    });

    expect(mockSyncFavoritos).toHaveBeenCalledWith([1, 2, 3]);
    expect(await AsyncStorage.getItem(KEY)).toBeNull();
    expect(client.getQueryData(favoritesKeys.guest)).toEqual([]);
  });

  it('buffer vazio = no-op (sem round-trip)', async () => {
    const { result } = renderHook(() => useFavoritesMerge(), { wrapper });
    await act(async () => {
      await result.current();
    });

    expect(mockSyncFavoritos).not.toHaveBeenCalled();
  });
});

describe('useFavoritesReset', () => {
  it('zera o buffer e remove a lista do Cliente do cache', async () => {
    await AsyncStorage.setItem(KEY, JSON.stringify([1, 2]));
    client.setQueryData(favoritesKeys.server, [{ id: 1 }]);

    const { result } = renderHook(() => useFavoritesReset(), { wrapper });
    await act(async () => {
      await result.current();
    });

    expect(await AsyncStorage.getItem(KEY)).toBeNull();
    expect(client.getQueryData(favoritesKeys.guest)).toEqual([]);
    expect(client.getQueryData(favoritesKeys.server)).toBeUndefined();
  });
});
