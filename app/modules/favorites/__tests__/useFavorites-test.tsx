/**
 * `useFavorites` — a logic do coração que abstrai as duas fontes (ADR 0006).
 * Convidado: buffer local (otimista + persistido). Logado: servidor (POST/DELETE).
 * Troca de sessão muda a fonte lida.
 *
 * `useAuth` e o service são mockados; o cache do React Query é o store real.
 */
import React from 'react';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useFavorites } from '@/modules/favorites';
import type { Produto } from '@/types/catalog';

const KEY = 'ua:favorites:guest';

let mockAuthed = false;
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ isAuthenticated: mockAuthed }),
}));

const mockGetFavoritos = jest.fn();
const mockAddFavorito = jest.fn();
const mockRemoveFavorito = jest.fn();
jest.mock('@/modules/favorites/services/favoritos', () => ({
  getFavoritos: () => mockGetFavoritos(),
  addFavorito: (id: number) => mockAddFavorito(id),
  removeFavorito: (id: number) => mockRemoveFavorito(id),
  syncFavoritos: jest.fn(),
}));

const produto = (id: number): Produto => ({
  id,
  title: `Produto ${id}`,
  categoria_id: 1,
  fotos: [],
  quantidades: [],
});

function wrapper({ children }: { children: React.ReactNode }) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

// Replica o QueryProvider de produção (`staleTime: 30s`) — sem isso, um buffer
// hidratado de `initialData` ficaria "fresco" e o storage nunca seria relido.
function prodWrapper({ children }: { children: React.ReactNode }) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false, staleTime: 1000 * 30 } },
  });
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(async () => {
  await AsyncStorage.clear();
  mockAuthed = false;
  mockGetFavoritos.mockReset().mockResolvedValue([]);
  mockAddFavorito.mockReset().mockResolvedValue(undefined);
  mockRemoveFavorito.mockReset().mockResolvedValue(undefined);
});

describe('useFavorites — convidado (buffer local)', () => {
  it('toggle adiciona (sem rede) e persiste no buffer', async () => {
    const { result } = renderHook(() => useFavorites(), { wrapper });
    await waitFor(() => expect(result.current.ids).toEqual([]));

    act(() => result.current.toggle(764));

    await waitFor(() => expect(result.current.ids).toEqual([764]));
    expect(result.current.isFavorite(764)).toBe(true);
    expect(mockAddFavorito).not.toHaveBeenCalled(); // convidado não bate na API

    const stored = await AsyncStorage.getItem(KEY);
    expect(JSON.parse(stored!)).toEqual([764]);
  });

  it('hidrata do storage na abertura fria mesmo com staleTime de produção', async () => {
    // Buffer já persistido de uma sessão anterior (app reaberto).
    await AsyncStorage.setItem(KEY, JSON.stringify([764, 768]));

    const { result } = renderHook(() => useFavorites(), { wrapper: prodWrapper });

    // Sem reler o storage, ficaria preso em [] por 30s — o bug que sumia os favoritos.
    await waitFor(() => expect(result.current.ids).toEqual([764, 768]));
    expect(result.current.isFavorite(764)).toBe(true);
  });

  it('toggle 2x no mesmo produto remove (idempotência do par add/remove)', async () => {
    const { result } = renderHook(() => useFavorites(), { wrapper });
    await waitFor(() => expect(result.current.ids).toEqual([]));

    act(() => result.current.toggle(764));
    await waitFor(() => expect(result.current.ids).toEqual([764]));

    act(() => result.current.toggle(764));
    await waitFor(() => expect(result.current.ids).toEqual([]));
    expect(result.current.isFavorite(764)).toBe(false);
  });
});

describe('useFavorites — logado (servidor)', () => {
  it('toggle de produto novo dispara POST (addFavorito)', async () => {
    mockAuthed = true;
    const { result } = renderHook(() => useFavorites(), { wrapper });
    await waitFor(() => expect(result.current.ids).toEqual([]));

    act(() => result.current.toggle(764));

    await waitFor(() => expect(mockAddFavorito).toHaveBeenCalledWith(764));
    expect(mockRemoveFavorito).not.toHaveBeenCalled();
  });

  it('toggle de produto já favoritado dispara DELETE e remove otimista', async () => {
    mockAuthed = true;
    // Carrega [764], e a revalidação pós-DELETE devolve [] (servidor sem o item).
    mockGetFavoritos.mockReset().mockResolvedValueOnce([produto(764)]).mockResolvedValue([]);

    const { result } = renderHook(() => useFavorites(), { wrapper });
    await waitFor(() => expect(result.current.ids).toEqual([764]));

    act(() => result.current.toggle(764));

    await waitFor(() => expect(mockRemoveFavorito).toHaveBeenCalledWith(764));
    await waitFor(() => expect(result.current.ids).toEqual([]));
  });
});

describe('useFavorites — troca de fonte guest↔logado', () => {
  it('lê o buffer quando convidado e a lista do servidor quando logado', async () => {
    await AsyncStorage.setItem(KEY, JSON.stringify([111]));
    mockGetFavoritos.mockReset().mockResolvedValue([produto(222)]);

    const { result, rerender } = renderHook(() => useFavorites(), { wrapper });
    await waitFor(() => expect(result.current.ids).toEqual([111]));

    mockAuthed = true;
    rerender({});

    await waitFor(() => expect(result.current.ids).toEqual([222]));
  });
});
