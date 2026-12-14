/**
 * Logic do detalhe testada em isolamento — sem renderizar a tela.
 * O service (fetch) é mockado; exercita o pattern: busca + mapear Produto →
 * ProductDetail + estado de seleção (embalagem/quantidade) + subtotal + estados
 * de "não encontrado".
 */
import React from 'react';
import { QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useProductDetail } from '@/modules/product';
import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import type { PaginationMeta } from '@/types/api';
import type { Produto, ProdutosPage } from '@/types/catalog';

const mockGetProductDetail = jest.fn();
jest.mock('@/modules/product/services/produto', () => ({
  getProductDetail: (id: number) => mockGetProductDetail(id),
}));

const produto = (overrides: Partial<Produto> = {}): Produto => ({
  id: 764,
  title: 'Adesivo Aranha G Preta',
  description: 'Refletivo.',
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos diversos', slug: 'adesivos-diversos', status_id: 1 },
  fotos: [{ id: 1, url: 'https://img/1.png' }],
  quantidades: [
    { id: 10, price: 24.9, prev_price: 29.0, quantidade: 10, label: 'Embalagem c/ 10' },
    { id: 11, price: 2.9, quantidade: 1, label: 'Unidade' },
  ],
  ...overrides,
});

function wrapper({ children }: { children: React.ReactNode }) {
  const client = criarQueryClientDeTeste();
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  mockGetProductDetail.mockReset();
  mockGetProductDetail.mockResolvedValue(produto());
});

describe('useProductDetail', () => {
  it('carrega e mapeia Produto (API) → ProductDetail (view)', async () => {
    const { result } = renderHook(() => useProductDetail('764'), { wrapper });

    expect(result.current.isLoading).toBe(true);
    expect(result.current.product).toBeUndefined();

    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });

    expect(mockGetProductDetail).toHaveBeenCalledWith(764);
    expect(result.current.notFound).toBe(false);
    expect(result.current.product?.title).toBe('Adesivo Aranha G Preta');
    expect(result.current.product?.tag).toBe('Adesivos diversos');
    expect(result.current.images).toEqual([{ uri: 'https://img/1.png' }]);
  });

  // #156: sem escolha, vem a mais econômica por unidade; sem economia, a primeira.
  it('pré-seleciona a embalagem mais econômica; sem economia, a primeira', async () => {
    mockGetProductDetail.mockResolvedValue(
      produto({
        quantidades: [
          { id: 1, price: 16, quantidade: 1, label: 'Unidade' },
          { id: 2, price: 700, quantidade: 50, label: 'Pacote com 50' },
        ],
      }),
    );
    const { result } = renderHook(() => useProductDetail('764'), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });
    expect(result.current.selectedPkg).toBe(1);
    act(() => result.current.selectPkg(0));
    expect(result.current.selectedPkg).toBe(0);
  });

  it('pacote com unitário mais caro (caso de prod) não é pré-selecionado', async () => {
    mockGetProductDetail.mockResolvedValue(
      produto({
        quantidades: [
          { id: 1, price: 16, quantidade: 1, label: 'Unidade' },
          { id: 2, price: 900, quantidade: 50, label: 'Pacote com 50' },
        ],
      }),
    );
    const { result } = renderHook(() => useProductDetail('764'), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });
    expect(result.current.selectedPkg).toBe(0);
  });

  it('subtotal recalcula a partir da embalagem selecionada (default = primeira) e da quantidade', async () => {
    const { result } = renderHook(() => useProductDetail('764'), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false), { timeout: 5000 });

    // default: a embalagem de 10 já é a mais econômica (2,49/un contra 2,90) e a primeira (24,90) × 1
    expect(result.current.selectedPkg).toBe(0);
    expect(result.current.subtotalLabel).toBe('24,90');

    act(() => result.current.incQty()); // qty 2 → 49,80
    expect(result.current.qty).toBe(2);
    expect(result.current.subtotalLabel).toBe('49,80');

    act(() => result.current.selectPkg(1)); // Unidade 2,90 × 2 → 5,80
    expect(result.current.subtotalLabel).toBe('5,80');

    act(() => result.current.decQty()); // qty 1 → 2,90
    act(() => result.current.decQty()); // clamp em 1
    expect(result.current.qty).toBe(1);
    expect(result.current.subtotalLabel).toBe('2,90');
  });

  it('id inválido (NaN) cai em notFound sem carregar e sem bater na API', () => {
    const { result } = renderHook(() => useProductDetail('abc'), { wrapper });

    expect(result.current.notFound).toBe(true);
    expect(result.current.isLoading).toBe(false);
    expect(result.current.product).toBeUndefined();
    expect(mockGetProductDetail).not.toHaveBeenCalled();
  });

  it('id não-positivo (0) cai em notFound sem bater na API', () => {
    const { result } = renderHook(() => useProductDetail('0'), { wrapper });

    expect(result.current.notFound).toBe(true);
    expect(result.current.isLoading).toBe(false);
    expect(result.current.product).toBeUndefined();
    expect(mockGetProductDetail).not.toHaveBeenCalled();
  });

  it('erro do service (404/rede) cai em notFound', async () => {
    mockGetProductDetail.mockRejectedValue(new Error('Not Found'));
    const { result } = renderHook(() => useProductDetail('999999'), { wrapper });

    await waitFor(() => expect(result.current.notFound).toBe(true), { timeout: 5000 });
    expect(result.current.product).toBeUndefined();
  });

  it('cache quente (produto já na listagem) → renderiza na hora, sem skeleton, revalidando em background', async () => {
    // Client com a infinite cache do catálogo já seedada com o mesmo Produto cru.
    const client = criarQueryClientDeTeste();
    const meta: PaginationMeta = { current_page: 1, last_page: 1, per_page: 24, total: 1 };
    const page: ProdutosPage = { data: [produto()], meta };
    client.setQueryData(catalogKeys.produtos({ categoriaId: 1 }), { pages: [page], pageParams: [1] });

    const seededWrapper = ({ children }: { children: React.ReactNode }) => (
      <QueryClientProvider client={client}>{children}</QueryClientProvider>
    );

    const { result } = renderHook(() => useProductDetail('764'), { wrapper: seededWrapper });

    // Sem flash: já no 1º render há produto e isLoading é false.
    expect(result.current.isLoading).toBe(false);
    expect(result.current.product?.title).toBe('Adesivo Aranha G Preta');

    // Mesmo com seed, revalida em background (initialDataUpdatedAt: 0 → stale).
    await waitFor(() => expect(mockGetProductDetail).toHaveBeenCalledWith(764), { timeout: 5000 });
  });
});
