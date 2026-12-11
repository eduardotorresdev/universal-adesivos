/**
 * `useRepeatOrder` — orquestração de "repetir pedido" (#77). Service de produto
 * mockado; cart injetado como parâmetro (mesmo padrão de `useCheckout`), então
 * não precisamos mockar `@/modules/cart`.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import type { ApiPedidoDetalhe, ApiPedidoItem } from '../types';
import type { Produto } from '@/types/catalog';

const mockGetProductDetail = jest.fn();
jest.mock('@/modules/product/services/produto', () => ({
  getProductDetail: (id: number) => mockGetProductDetail(id),
}));

import { useRepeatOrder } from '../logic/useRepeatOrder';

const item = (overrides: Partial<ApiPedidoItem> = {}): ApiPedidoItem => ({
  id: 1,
  title: 'Adesivo Aranha G Preta',
  quantidade: 2,
  price: 49.8,
  original_id: 764,
  categoria_id: 3,
  quantidades: { id: 10, price: 24.9, quantidade: 10, quantidade_tipo_id: 1, label: 'Embalagem c/ 10' },
  fotos: { id: 5, url: 'https://cdn/produto.jpg' },
  ...overrides,
});

const detalhe = (overrides: Partial<ApiPedidoDetalhe> = {}): ApiPedidoDetalhe => ({
  id: 100,
  status: 'confirmado',
  status_label: 'Confirmado',
  status_class: 'info',
  valor: 49.8,
  volumes: 2,
  economia: 0,
  created_at: '2026-05-28T14:32:00',
  produtos: [item()],
  status_eventos: [{ de: null, para: 'confirmado', created_at: '2026-05-28T14:32:00' }],
  ...overrides,
});

const produto = (overrides: Partial<Produto> = {}): Produto => ({
  id: 764,
  title: 'Adesivo Aranha G Preta',
  categoria_id: 3,
  categoria: { id: 3, title: 'Adesivos diversos', slug: 'adesivos-diversos', status_id: 1 },
  fotos: [{ id: 5, url: 'https://cdn/produto.jpg' }],
  quantidades: [{ id: 4890, price: 24.9, quantidade: 10, quantidade_tipo_id: 1, label: 'Embalagem c/ 10' }],
  ...overrides,
});

let client: QueryClient;
function wrapper({ children }: { children: React.ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

function makeCart() {
  const calls: string[] = [];
  return {
    calls,
    clear: jest.fn(async () => {
      calls.push('clear');
    }),
    replaceAll: jest.fn(async () => {
      calls.push('replaceAll');
    }),
  };
}

beforeEach(() => {
  jest.clearAllMocks();
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});

describe('useRepeatOrder', () => {
  it('T10 replace: clear() é chamado antes de replaceAll()', async () => {
    mockGetProductDetail.mockResolvedValueOnce(produto());
    const cart = makeCart();
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    await act(async () => {
      await result.current.repeat(detalhe(), cart);
    });

    expect(cart.calls).toEqual(['clear', 'replaceAll']);
  });

  it('T11 replaceAll em 1 chamada com todas as linhas (lote, não N add() sequenciais)', async () => {
    mockGetProductDetail.mockImplementation((id: number) => Promise.resolve(produto({ id })));
    const cart = makeCart();
    const produtos = [item({ id: 1, original_id: 764, quantidade: 2 }), item({ id: 2, original_id: 765, quantidade: 3 })];
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    await act(async () => {
      await result.current.repeat(detalhe({ produtos }), cart);
    });

    expect(cart.replaceAll).toHaveBeenCalledTimes(1);
    expect(cart.replaceAll).toHaveBeenCalledWith([
      { product: expect.objectContaining({ id: 764 }), quantidade_produto_id: 4890, quantidade: 2 },
      { product: expect.objectContaining({ id: 765 }), quantidade_produto_id: 4890, quantidade: 3 },
    ]);
  });

  it('preserva variacoes (versão/cor) do pedido nas linhas do replaceAll', async () => {
    mockGetProductDetail.mockResolvedValueOnce(produto());
    const cart = makeCart();
    const variacoes = [
      { opcoes: ['KS / Vermelho'], quantidade: 2, variante: { versao: 'KS', cor: { nome: 'Vermelho', hex: '#d92828' } } },
    ];
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    await act(async () => {
      await result.current.repeat(detalhe({ produtos: [item({ variacoes })] }), cart);
    });

    expect((cart.replaceAll.mock.calls[0] as any[])[0][0].variacoes).toEqual(variacoes);
  });

  it('T12 resultado ok traz skippedCount e changedProductIds para o presenter navegar', async () => {
    mockGetProductDetail.mockResolvedValueOnce(produto());
    const cart = makeCart();
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.repeat>> | undefined;
    await act(async () => {
      outcome = await result.current.repeat(detalhe(), cart);
    });

    expect(outcome).toEqual({ ok: true, skippedCount: 0, changedProductIds: [] });
  });

  it('T13 zero disponíveis (D2): não chama clear/replaceAll e devolve ok:false', async () => {
    const cart = makeCart();
    const produtos = [item({ original_id: null })];
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.repeat>> | undefined;
    await act(async () => {
      outcome = await result.current.repeat(detalhe({ produtos }), cart);
    });

    expect(outcome).toEqual({ ok: false });
    expect(cart.clear).not.toHaveBeenCalled();
    expect(cart.replaceAll).not.toHaveBeenCalled();
  });

  it('T14 fetch 404 tolerado: 1 resolve, 1 rejeita — replaceAll só com a line resolvida, sem exceção propagada', async () => {
    mockGetProductDetail.mockImplementation((id: number) =>
      id === 764 ? Promise.resolve(produto({ id })) : Promise.reject(new Error('404')),
    );
    const cart = makeCart();
    const produtos = [item({ id: 1, original_id: 764 }), item({ id: 2, original_id: 999 })];
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.repeat>> | undefined;
    await act(async () => {
      outcome = await result.current.repeat(detalhe({ produtos }), cart);
    });

    expect(outcome).toEqual({ ok: true, skippedCount: 1, changedProductIds: [] });
    expect(cart.replaceAll).toHaveBeenCalledTimes(1);
    expect(cart.replaceAll).toHaveBeenCalledWith([
      expect.objectContaining({ product: expect.objectContaining({ id: 764 }) }),
    ]);
  });

  it('T15 param de substituição: changedProductIds contém o produto com embalagem trocada', async () => {
    mockGetProductDetail.mockResolvedValueOnce(
      produto({
        quantidades: [
          { id: 20, price: 5, quantidade: 5, label: 'Embalagem c/ 5' },
          { id: 21, price: 9, quantidade: 12, label: 'Embalagem c/ 12' },
        ],
      }),
    );
    const cart = makeCart();
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.repeat>> | undefined;
    await act(async () => {
      outcome = await result.current.repeat(detalhe(), cart);
    });

    expect(outcome).toEqual({ ok: true, skippedCount: 0, changedProductIds: [764] });
  });

  it('T16 isRepeating vira true no início e false no finally (mesmo em erro)', async () => {
    mockGetProductDetail.mockResolvedValueOnce(produto());
    const cart = makeCart();
    cart.clear.mockImplementationOnce(() => Promise.reject(new Error('network')));
    const { result } = renderHook(() => useRepeatOrder(), { wrapper });

    expect(result.current.isRepeating).toBe(false);

    let thrown: unknown;
    await act(async () => {
      try {
        await result.current.repeat(detalhe(), cart);
      } catch (e) {
        thrown = e;
      }
    });

    expect(thrown).toBeInstanceOf(Error);
    await waitFor(() => expect(result.current.isRepeating).toBe(false));
  });
});
