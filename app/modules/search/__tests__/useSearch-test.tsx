/**
 * Logic da busca testada em isolamento — sem renderizar a tela.
 * O service (fetch) é mockado; exercita debounce + mín. 3 chars, o mapeamento
 * Produto→Product, a contagem real (`meta.total`) e os estados de mode.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useSearch } from '@/modules/search';
import type { Produto, ProdutosPage } from '@/types/catalog';

const mockGetSearchProdutos = jest.fn();
jest.mock('@/modules/search/services/produtos', () => ({
  getSearchProdutos: (params: unknown) => mockGetSearchProdutos(params),
}));

const produto = (id: number, overrides: Partial<Produto> = {}): Produto => ({
  id,
  title: `Produto ${id}`,
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos', slug: 'adesivos', status_id: 1 },
  fotos: [{ id: id * 10, url: `https://img/${id}.png` }],
  quantidades: [{ id: id * 100, price: 10, prev_price: 12, quantidade: 1, label: 'Unidade' }],
  ...overrides,
});

const page = (data: Produto[], total = data.length): ProdutosPage => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 20, total },
});

// Página com meta controlada (current_page/last_page/total) — p/ exercitar paginação.
const pageAt = (
  data: Produto[],
  meta: { current_page: number; last_page: number; total: number },
): ProdutosPage => ({
  data,
  meta: { per_page: 20, ...meta },
});

function wrapper({ children }: { children: React.ReactNode }) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  jest.useFakeTimers();
  mockGetSearchProdutos.mockReset();
  mockGetSearchProdutos.mockResolvedValue(page([produto(1), produto(2)], 118));
});

afterEach(() => {
  jest.useRealTimers();
});

describe('useSearch', () => {
  it('1–2 chars não disparam a API e a tela fica em repouso (empty)', async () => {
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.setQuery('ad'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(400);
    });

    expect(mockGetSearchProdutos).not.toHaveBeenCalled();
    expect(result.current.mode).toBe('empty');
    expect(result.current.results).toEqual([]);
  });

  it('3+ chars disparam a API após o debounce de 350ms', async () => {
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.setQuery('ade'));
    // Antes do debounce: nada ainda.
    await act(async () => {
      await jest.advanceTimersByTimeAsync(349);
    });
    expect(mockGetSearchProdutos).not.toHaveBeenCalled();

    // Cruzou os 350ms → comete o termo e busca.
    await act(async () => {
      await jest.advanceTimersByTimeAsync(1);
    });
    expect(mockGetSearchProdutos).toHaveBeenCalledWith(
      expect.objectContaining({ search: 'ade', perPage: 20 }),
    );
  });

  it('mapeia Produto → Product, expõe meta.total como count e fica em results', async () => {
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.setQuery('adesivo'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(350);
    });
    await waitFor(() => expect(result.current.mode).toBe('results'));

    expect(result.current.results).toHaveLength(2);
    const [first] = result.current.results;
    expect(first.tag).toBe('Adesivos');
    expect(first.pkgs).toEqual([{ id: 100, label: 'Unidade', price: 10, prev: 12 }]);
    expect(first.img).toEqual({ uri: 'https://img/1.png' });
    expect(result.current.count).toBe(118); // total do meta, não results.length
  });

  it('submit dispara imediatamente, sem esperar o debounce', async () => {
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.submit('manete'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(0);
    });

    expect(mockGetSearchProdutos).toHaveBeenCalledWith(
      expect.objectContaining({ search: 'manete' }),
    );
  });

  it('0 resultados: mode results com count 0 e lista vazia', async () => {
    mockGetSearchProdutos.mockResolvedValue(page([], 0));
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.submit('zzzzz'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(0);
    });
    await waitFor(() => expect(result.current.mode).toBe('results'));

    expect(result.current.count).toBe(0);
    expect(result.current.results).toEqual([]);
  });

  it('infinite scroll: loadMore busca a página 2 (per_page=20) e concatena os resultados', async () => {
    mockGetSearchProdutos.mockImplementation((params: { page?: number }) =>
      Promise.resolve(
        params.page === 2
          ? pageAt([produto(3), produto(4)], { current_page: 2, last_page: 2, total: 4 })
          : pageAt([produto(1), produto(2)], { current_page: 1, last_page: 2, total: 4 }),
      ),
    );
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.submit('adesivo'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(0);
    });
    await waitFor(() => expect(result.current.results).toHaveLength(2));
    // 1ª página pediu per_page=20 e nenhum page (default = 1).
    expect(mockGetSearchProdutos).toHaveBeenCalledWith(
      expect.objectContaining({ search: 'adesivo', perPage: 20 }),
    );

    act(() => result.current.loadMore());
    await act(async () => {
      await jest.advanceTimersByTimeAsync(0);
    });
    await waitFor(() => expect(result.current.results).toHaveLength(4));

    // Pediu a página 2 e concatenou ambas as páginas, em ordem.
    expect(mockGetSearchProdutos).toHaveBeenCalledWith(expect.objectContaining({ page: 2 }));
    expect(result.current.results.map((p) => p.id)).toEqual([1, 2, 3, 4]);
  });

  it('loadMore é no-op quando não há próxima página', async () => {
    // mock default: last_page 1 → sem próxima página.
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.submit('adesivo'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(0);
    });
    await waitFor(() => expect(result.current.mode).toBe('results'));
    expect(mockGetSearchProdutos).toHaveBeenCalledTimes(1);

    act(() => result.current.loadMore());
    await act(async () => {
      await jest.advanceTimersByTimeAsync(0);
    });
    // Não buscou de novo: hasNextPage é false.
    expect(mockGetSearchProdutos).toHaveBeenCalledTimes(1);
  });

  it('recolher para <3 chars volta ao repouso e desabilita a busca', async () => {
    const { result } = renderHook(() => useSearch(), { wrapper });

    act(() => result.current.setQuery('adesivo'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(350);
    });
    await waitFor(() => expect(result.current.mode).toBe('results'));

    act(() => result.current.setQuery('ad'));
    await act(async () => {
      await jest.advanceTimersByTimeAsync(400);
    });
    expect(result.current.mode).toBe('empty');
  });
});
