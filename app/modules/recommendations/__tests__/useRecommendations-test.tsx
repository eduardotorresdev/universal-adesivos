/**
 * Logic de Recomendação testada em isolamento (U1–U8, plano #94): payload e
 * mapper puros, presenter escondendo a seção quando o pool vem vazio, dedupe de
 * vista por chave, payload da impressão, query desabilitada com carrinho vazio,
 * estabilidade da queryKey e embalagem default do "adicionar recomendado".
 * Mocka o service (não o axios), espelha `modules/cart/__tests__/useCart-test.tsx`.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react-native';

import type { Produto } from '@/types/catalog';
import { buildConsultaPayload } from '../logic/payload';
import { mapRecomendacao } from '../logic/mapRecomendacao';
import { useRecommendations } from '../logic/useRecommendations';
import { cartSignature, recommendationsKeys } from '../queries/recommendationsKeys';
import type { RawRecomendacao } from '../types';

const mockGetDeviceId = jest.fn();
jest.mock('@/lib/deviceId', () => ({
  getDeviceId: (...a: unknown[]) => mockGetDeviceId(...a),
}));

const mockPostRecomendacoes = jest.fn();
const mockPostImpressao = jest.fn();
jest.mock('../services/recommendations', () => ({
  postRecomendacoes: (...a: unknown[]) => mockPostRecomendacoes(...a),
  postImpressao: (...a: unknown[]) => mockPostImpressao(...a),
}));

const produtoRaw: Produto = {
  id: 7,
  title: 'Adesivo Estrela',
  categoria_id: 2,
  categoria: { id: 2, title: 'Adesivos', slug: 'adesivos', status_id: 1 },
  fotos: [{ id: 1, url: 'https://img/7.png' }],
  quantidades: [{ id: 20, price: 9.9, prev_price: 12.9, quantidade: 1, label: 'Unidade' }],
};

let client: QueryClient;
function wrapper({ children }: { children: React.ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  jest.clearAllMocks();
  mockGetDeviceId.mockResolvedValue('dev-1');
  client = criarQueryClientDeTeste();
});

describe('buildConsultaPayload (puro)', () => {
  it('mapeia ids e device_id (U1)', () => {
    expect(buildConsultaPayload([3, 7], 'dev-1')).toEqual({
      produtos: [{ id: 3 }, { id: 7 }],
      device_id: 'dev-1',
    });
  });
});

describe('mapRecomendacao (puro)', () => {
  it('mapeia o produto da API para o card (U2)', () => {
    const raw: RawRecomendacao = { recomendacao_id: 5, produto: produtoRaw };
    const view = mapRecomendacao(raw);
    expect(view.recomendacaoId).toBe(5);
    expect(view.product).toMatchObject({
      id: 7,
      title: 'Adesivo Estrela',
      pkgs: [{ id: 20, label: 'Unidade', price: 9.9, prev: 12.9 }],
    });
  });
});

describe('cartSignature / recommendationsKeys (puro)', () => {
  it('é estável independente da ordem dos ids (U7)', () => {
    expect(cartSignature([3, 7])).toBe(cartSignature([7, 3]));
    expect(recommendationsKeys.forCart([3, 7])).toEqual(recommendationsKeys.forCart([7, 3]));
  });
});

describe('useRecommendations', () => {
  it('esconde a seção quando o pool vem vazio (U3)', async () => {
    mockPostRecomendacoes.mockResolvedValue({ recomendacoes: [] });
    const { result } = renderHook(() => useRecommendations([1], jest.fn()), { wrapper });

    await waitFor(() => expect(mockPostRecomendacoes).toHaveBeenCalled());
    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.items).toEqual([]);
  });

  it('tira da lista o produto do brinde já ganho no carrinho (#149)', async () => {
    const outro = { ...produtoRaw, id: 8, title: 'Chaveiro' };
    mockPostRecomendacoes.mockResolvedValue({
      recomendacoes: [
        { recomendacao_id: 5, produto: produtoRaw },
        { recomendacao_id: 6, produto: outro },
      ],
    });
    const { result, rerender } = renderHook(
      ({ brindeId }: { brindeId?: number }) => useRecommendations([1], jest.fn(), brindeId),
      { wrapper, initialProps: { brindeId: 8 } },
    );
    await waitFor(() => expect(result.current.items).toHaveLength(1));
    expect(result.current.items[0].product.id).toBe(7);

    // Sem brinde ganho, o produto volta a ser recomendável.
    rerender({ brindeId: undefined });
    expect(result.current.items.map((i) => i.product.id)).toEqual([7, 8]);
  });

  it('não busca quando o carrinho está vazio (U6)', async () => {
    const { result } = renderHook(() => useRecommendations([], jest.fn()), { wrapper });

    await waitFor(() => expect(mockGetDeviceId).toHaveBeenCalled());
    expect(mockPostRecomendacoes).not.toHaveBeenCalled();
    expect(result.current.items).toEqual([]);
  });

  it('dispara a impressão 1x por chave — dedupe; chaves distintas geram N posts (U4)', async () => {
    mockPostRecomendacoes.mockResolvedValue({
      recomendacoes: [{ recomendacao_id: 5, produto: produtoRaw }],
    });
    const { result } = renderHook(() => useRecommendations([1], jest.fn()), { wrapper });
    await waitFor(() => expect(result.current.items).toHaveLength(1));

    const item = result.current.items[0];
    result.current.reportView(item);
    result.current.reportView(item);
    expect(mockPostImpressao).toHaveBeenCalledTimes(1);

    const outroItem = { ...item, recomendacaoId: 9 };
    result.current.reportView(outroItem);
    expect(mockPostImpressao).toHaveBeenCalledTimes(2);
  });

  it('a impressão usa produto.id como produto_recomendado_id (U5)', async () => {
    mockPostRecomendacoes.mockResolvedValue({
      recomendacoes: [{ recomendacao_id: 5, produto: produtoRaw }],
    });
    const { result } = renderHook(() => useRecommendations([1], jest.fn()), { wrapper });
    await waitFor(() => expect(result.current.items).toHaveLength(1));

    result.current.reportView(result.current.items[0]);

    expect(mockPostImpressao).toHaveBeenCalledWith({
      recomendacao_id: 5,
      produto_recomendado_id: 7,
      device_id: 'dev-1',
    });
  });

  it('adicionar recomendado sem economia usa a 1ª embalagem (U8)', async () => {
    mockPostRecomendacoes.mockResolvedValue({
      recomendacoes: [{ recomendacao_id: 5, produto: produtoRaw }],
    });
    const addToCart = jest.fn();
    const { result } = renderHook(() => useRecommendations([1], addToCart), { wrapper });
    await waitFor(() => expect(result.current.items).toHaveLength(1));

    result.current.addRecommended(result.current.items[0].product);

    expect(addToCart).toHaveBeenCalledWith({
      product: result.current.items[0].product,
      quantidade_produto_id: 20,
    });
  });

  it('adicionar recomendado usa a embalagem mais econômica, como o catálogo (#156)', async () => {
    mockPostRecomendacoes.mockResolvedValue({
      recomendacoes: [
        {
          recomendacao_id: 5,
          produto: {
            ...produtoRaw,
            quantidades: [
              { id: 30, price: 16, quantidade: 1, label: 'Unidade' },
              { id: 31, price: 700, quantidade: 50, label: 'Pacote com 50' },
            ],
          },
        },
      ],
    });
    const addToCart = jest.fn();
    const { result } = renderHook(() => useRecommendations([1], addToCart), { wrapper });
    await waitFor(() => expect(result.current.items).toHaveLength(1));

    result.current.addRecommended(result.current.items[0].product);

    expect(addToCart).toHaveBeenCalledWith(expect.objectContaining({ quantidade_produto_id: 31 }));
  });
});
