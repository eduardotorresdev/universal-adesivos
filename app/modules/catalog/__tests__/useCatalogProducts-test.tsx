/**
 * Logic do catálogo testada em isolamento — sem renderizar a tela.
 * O service (fetch) é mockado; exercita o pattern: a regra de negócio (montar
 * params + mapear Produto→Product) roda só com a query por baixo.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useCatalogProducts } from '@/modules/catalog';
import type { Produto, ProdutosPage } from '@/types/catalog';

const mockGetCatalogProdutos = jest.fn();
jest.mock('@/modules/catalog/services/produtos', () => ({
  getCatalogProdutos: (params: unknown) => mockGetCatalogProdutos(params),
}));

const produto = (id: number, overrides: Partial<Produto> = {}): Produto => ({
  id,
  title: `Produto ${id}`,
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos', slug: 'adesivos', status_id: 1 },
  fotos: [{ id: id * 10, url: `https://img/${id}.png` }],
  quantidades: [
    { id: id * 100, price: 10, prev_price: 12, quantidade: 1, label: 'Unidade' },
  ],
  ...overrides,
});

const page = (data: Produto[], total = data.length): ProdutosPage => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 20, total },
});

function wrapper({ children }: { children: React.ReactNode }) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  mockGetCatalogProdutos.mockReset();
  mockGetCatalogProdutos.mockResolvedValue(page([produto(1), produto(2)], 596));
});

describe('useCatalogProducts', () => {
  it('mapeia Produto (API) → Product (view) e expõe meta.total como count', async () => {
    const { result } = renderHook(() => useCatalogProducts(), { wrapper });

    expect(result.current.isLoading).toBe(true);
    expect(result.current.products).toEqual([]);

    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });

    expect(result.current.products).toHaveLength(2);
    const [first] = result.current.products;
    expect(first.tag).toBe('Adesivos');
    expect(first.pkgs).toEqual([{ id: 100, label: 'Unidade', price: 10, prev: 12 }]);
    expect(first.img).toEqual({ uri: 'https://img/1.png' });
    expect(first.promo).toBe(true);
    expect(result.current.count).toBe(596); // total do meta, não products.length
  });

  it('applyFiltros comete a seleção e deriva filterCount', async () => {
    const { result } = renderHook(() => useCatalogProducts(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });

    act(() => result.current.applyFiltros({ tipo_produto: ['protetores', 'capas'] }));
    expect(result.current.filterCount).toBe(2);

    await waitFor(() =>
      expect(mockGetCatalogProdutos).toHaveBeenLastCalledWith(
        expect.objectContaining({ filtros: { tipo_produto: ['protetores', 'capas'] } }),
      ),
    );
  });
});
