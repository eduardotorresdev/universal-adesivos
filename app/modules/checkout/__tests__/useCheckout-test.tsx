/**
 * Checkout module — logic testada em isolamento. Cobre: montagem do payload,
 * validação de convidado, despacho do POST, tratamento do 422 stale e sucesso.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook } from '@testing-library/react-native';
import { AxiosError } from 'axios';

import type { CartLineView } from '@/modules/cart';
import { buildPedidoPayload } from '../logic/buildPedidoPayload';
import { useCheckout } from '../logic/useCheckout';

// ---------------------------------------------------------------------------
// Mocks
// ---------------------------------------------------------------------------

const mockPostPedido = jest.fn();
jest.mock('../services/pedidos', () => ({
  postPedido: (...args: unknown[]) => mockPostPedido(...args),
}));

const mockReadGuestCupom = jest.fn();
const mockClearGuestCupom = jest.fn();
jest.mock('@/lib/cartStorage', () => ({
  readGuestCupom: (...a: unknown[]) => mockReadGuestCupom(...a),
  clearGuestCupom: (...a: unknown[]) => mockClearGuestCupom(...a),
}));

// ---------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------

const line: CartLineView = {
  produto_id: 42,
  quantidade_produto_id: 10,
  qty: 2,
  pkgIndex: 0,
  product: {
    id: 42,
    title: 'Adesivo Aranha',
    tag: 'Adesivos',
    img: { uri: 'https://img/42.png' },
    pkgs: [{ id: 10, label: 'Embalagem c/ 10', price: 24.9 }],
  },
};

const mockClear = jest.fn();

let client: QueryClient;
function wrapper({ children }: { children: React.ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  jest.clearAllMocks();
  mockReadGuestCupom.mockResolvedValue(null);
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});

// ---------------------------------------------------------------------------
// buildPedidoPayload (função pura)
// ---------------------------------------------------------------------------

describe('buildPedidoPayload', () => {
  it('build_payload_maps_lines_to_produto_refs_only', () => {
    const payload = buildPedidoPayload([line], {}, false);
    expect(payload.produtos).toEqual([
      { id: 42, quantidade: 2, quantidade_produto: { id: 10 } },
    ]);
    expect(payload.produtos[0]).not.toHaveProperty('title');
    expect(payload.produtos[0]).not.toHaveProperty('categoria_id');
    expect(payload.produtos[0]).not.toHaveProperty('foto');
    expect(payload).not.toHaveProperty('usuario_id');
  });

  it('logged_payload_omits_nome_telefone_and_usuario_id', () => {
    const payload = buildPedidoPayload([line], { nome: 'João', telefone: '85999' }, true);
    expect(payload).not.toHaveProperty('nome');
    expect(payload).not.toHaveProperty('telefone');
    expect(payload).not.toHaveProperty('usuario_id');
  });

  it('guest inclui optin_whatsapp quando marcado; ausente quando não', () => {
    const marcado = buildPedidoPayload([line], { nome: 'João', telefone: '85999', optinWhatsapp: true }, false);
    expect(marcado.optin_whatsapp).toBe(true);

    const desmarcado = buildPedidoPayload([line], { nome: 'João', telefone: '85999', optinWhatsapp: false }, false);
    expect(desmarcado).not.toHaveProperty('optin_whatsapp');

    const semFlag = buildPedidoPayload([line], { nome: 'João', telefone: '85999' }, false);
    expect(semFlag).not.toHaveProperty('optin_whatsapp');
  });

  it('logado nunca envia optin_whatsapp mesmo se marcado', () => {
    const logged = buildPedidoPayload([line], { nome: 'João', telefone: '85999', optinWhatsapp: true }, true);
    expect(logged).not.toHaveProperty('optin_whatsapp');
  });

  it('U14 guest inclui cupom_codigo do store; logado ignora', () => {
    const guest = buildPedidoPayload([line], { nome: 'João', telefone: '85999' }, false, 'DESC10');
    expect(guest.cupom_codigo).toBe('DESC10');

    const logged = buildPedidoPayload([line], {}, true, 'DESC10');
    expect(logged).not.toHaveProperty('cupom_codigo');

    const guestSemCupom = buildPedidoPayload([line], { nome: 'J', telefone: '9' }, false, null);
    expect(guestSemCupom).not.toHaveProperty('cupom_codigo');
  });
});

// ---------------------------------------------------------------------------
// useCheckout
// ---------------------------------------------------------------------------

describe('useCheckout', () => {
  it('guest_submit_requires_nome_and_telefone', async () => {
    const { result } = renderHook(() => useCheckout(), { wrapper });

    await expect(
      act(() =>
        result.current.submit([line], {}, {
          isAuthenticated: false,
          onSuccessClearCart: mockClear,
        }),
      ),
    ).rejects.toThrow('Nome e telefone são obrigatórios');

    expect(mockPostPedido).not.toHaveBeenCalled();
    expect(mockClear).not.toHaveBeenCalled();
  });

  it('stale_422_surfaces_items_without_clearing_or_navigating', async () => {
    const staleItems = [{ index: 0, produto_id: 42 }];
    const axiosError = new AxiosError('stale', '422', undefined, undefined, {
      status: 422,
      data: { code: 'CART_ITEM_STALE_QUANTIDADE', items: staleItems },
    } as any);
    mockPostPedido.mockRejectedValueOnce(axiosError);

    const { result } = renderHook(() => useCheckout(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.submit>> | undefined;
    await act(async () => {
      outcome = await result.current.submit(
        [line],
        { nome: 'João', telefone: '85999' },
        { isAuthenticated: false, onSuccessClearCart: mockClear },
      );
    });

    expect(outcome).toEqual({ ok: false, staleItems });
    expect(mockClear).not.toHaveBeenCalled();
  });

  it('U15 guest sends cupom_codigo and 422 CUPOM_* returns typed coupon error', async () => {
    mockReadGuestCupom.mockResolvedValue('DESC10');
    const axiosError = new AxiosError('cupom', '422', undefined, undefined, {
      status: 422,
      data: { code: 'CUPOM_EXIGE_LOGIN' },
    } as any);
    mockPostPedido.mockRejectedValueOnce(axiosError);

    const { result } = renderHook(() => useCheckout(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.submit>> | undefined;
    await act(async () => {
      outcome = await result.current.submit(
        [line],
        { nome: 'João', telefone: '85999' },
        { isAuthenticated: false, onSuccessClearCart: mockClear },
      );
    });

    // cupom do store entrou no payload
    expect(mockPostPedido).toHaveBeenCalledWith(
      expect.objectContaining({ cupom_codigo: 'DESC10' }),
    );
    // erro tipado de cupom (não sucesso, não stale), store guest limpo (auto-heal)
    expect(outcome).toEqual({ ok: false, couponErrorCode: 'CUPOM_EXIGE_LOGIN' });
    expect(mockClearGuestCupom).toHaveBeenCalled();
    expect(mockClear).not.toHaveBeenCalled();
  });

  it('successful_submit_clears_cart_and_returns_pedido_number', async () => {
    mockPostPedido.mockResolvedValueOnce({ id: 99, valor: 49.8 });

    const { result } = renderHook(() => useCheckout(), { wrapper });

    let outcome: Awaited<ReturnType<typeof result.current.submit>> | undefined;
    await act(async () => {
      outcome = await result.current.submit(
        [line],
        { nome: 'João', telefone: '85999' },
        { isAuthenticated: false, onSuccessClearCart: mockClear },
      );
    });

    expect(mockClear).toHaveBeenCalledTimes(1);
    expect(outcome).toEqual({ ok: true, pedido: { id: 99, valor: 49.8 }, brindeEsgotado: false });
  });
});

describe('aviso de brinde esgotado', () => {
  const exibido = { brindeId: 1, nome: 'Grampo' };
  const opts = { isAuthenticated: true, onSuccessClearCart: mockClear };

  it('sinaliza quando a revisão mostrava brinde e o pedido veio sem brinde', async () => {
    mockPostPedido.mockResolvedValue({ id: 7, brinde: null });
    const { result } = renderHook(() => useCheckout(), { wrapper });
    const res = await result.current.submit([line], {}, { ...opts, brindeExibido: exibido });
    expect(res).toMatchObject({ ok: true, pedido: { id: 7 }, brindeEsgotado: true });
  });

  it('não sinaliza com o mesmo brinde, com outro brinde, nem sem brinde exibido', async () => {
    const { result } = renderHook(() => useCheckout(), { wrapper });
    mockPostPedido.mockResolvedValue({ id: 7, brinde: { brinde_id: 1, nome: 'Grampo' } });
    const mesmo = await result.current.submit([line], {}, { ...opts, brindeExibido: exibido });
    mockPostPedido.mockResolvedValue({ id: 8, brinde: { brinde_id: 2, nome: 'Outro' } });
    const outro = await result.current.submit([line], {}, { ...opts, brindeExibido: exibido });
    mockPostPedido.mockResolvedValue({ id: 9, brinde: null });
    const nenhum = await result.current.submit([line], {}, opts);

    expect([mesmo, outro, nenhum].map((r) => r.ok && r.brindeEsgotado)).toEqual([false, false, false]);
  });
});
