/**
 * Logic do carrinho testada em isolamento — o reducer puro, o `useCart` no modo
 * convidado (buffer local) e no modo Cliente (servidor mockado, update otimista),
 * e o merge do buffer no login. Sem renderizar tela.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { AxiosError } from 'axios';

import {
  clearGuestCupom,
  readCartBuffer,
  readGuestCupom,
  writeCartBuffer,
  writeGuestCupom,
  type GuestCartLine,
} from '@/lib/cartStorage';
import type { Product } from '@/mocks/products';
import { applyCartOp, useCart } from '@/modules/cart/logic/useCart';
import { useLoginCliente } from '@/hooks/useAuth';
import type { ApiCartResponse } from '@/modules/cart/types';

// Login alterna entre convidado/Cliente por teste.
let mockAuthed = false;
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ isAuthenticated: mockAuthed }),
}));

const mockGetCart = jest.fn();
const mockAddItem = jest.fn();
const mockPatchItem = jest.fn();
const mockRemoveItem = jest.fn();
const mockClearItems = jest.fn();
const mockSyncCart = jest.fn();
const mockApplyCoupon = jest.fn();
const mockRemoveCoupon = jest.fn();
const mockValidateCart = jest.fn();
jest.mock('@/modules/cart/services/cart', () => ({
  getCart: (...a: unknown[]) => mockGetCart(...a),
  addItem: (...a: unknown[]) => mockAddItem(...a),
  patchItem: (...a: unknown[]) => mockPatchItem(...a),
  removeItem: (...a: unknown[]) => mockRemoveItem(...a),
  clearItems: (...a: unknown[]) => mockClearItems(...a),
  syncCart: (...a: unknown[]) => mockSyncCart(...a),
  applyCoupon: (...a: unknown[]) => mockApplyCoupon(...a),
  removeCoupon: (...a: unknown[]) => mockRemoveCoupon(...a),
  validateCart: (...a: unknown[]) => mockValidateCart(...a),
}));

const mockLoginCliente = jest.fn();
jest.mock('@/services/auth', () => ({
  loginCliente: (...a: unknown[]) => mockLoginCliente(...a),
  logoutCliente: jest.fn(),
  recuperarSenha: jest.fn(),
  atualizarSenha: jest.fn(),
}));

const aranha: Product = {
  id: 764,
  title: 'Adesivo Aranha',
  tag: 'Adesivos',
  img: { uri: 'https://img/764.png' },
  pkgs: [
    { id: 10, label: 'Embalagem c/ 10', price: 24.9, prev: 29 },
    { id: 11, label: 'Unidade', price: 2.9 },
  ],
};

let client: QueryClient;
function wrapper({ children }: { children: React.ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(async () => {
  mockAuthed = false;
  jest.clearAllMocks();
  client = criarQueryClientDeTeste();
  await writeCartBuffer([]);
  await clearGuestCupom();
});

describe('applyCartOp (reducer puro)', () => {
  const view = {
    id: null,
    status: null,
    itens: [],
    cupom: null,
    desconto: 0,
    brinde: { ganho: null, progresso: null },
  };

  it('upsert não duplica o produto — soma a quantidade', () => {
    const once = applyCartOp(view, { type: 'upsert', input: { product: aranha, quantidade_produto_id: 10, quantidade: 2 } });
    const twice = applyCartOp(once, { type: 'upsert', input: { product: aranha, quantidade_produto_id: 10, quantidade: 1 } });
    expect(twice.itens).toHaveLength(1);
    expect(twice.itens[0].qty).toBe(3);
  });

  it('setQty <= 0 remove a linha', () => {
    const added = applyCartOp(view, { type: 'upsert', input: { product: aranha, quantidade_produto_id: 10 } });
    const removed = applyCartOp(added, { type: 'setQty', produtoId: 764, qty: 0 });
    expect(removed.itens).toHaveLength(0);
  });

  it('setEmbalagem troca o pkgIndex e o quantidade_produto_id', () => {
    const added = applyCartOp(view, { type: 'upsert', input: { product: aranha, quantidade_produto_id: 10 } });
    const swapped = applyCartOp(added, { type: 'setEmbalagem', produtoId: 764, quantidadeProdutoId: 11 });
    expect(swapped.itens[0].quantidade_produto_id).toBe(11);
    expect(swapped.itens[0].pkgIndex).toBe(1);
  });
});

describe('useCart — convidado (buffer local)', () => {
  it('adiciona, persiste no buffer e incrementa sem duplicar', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 2 });
    });
    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 1 });
    });

    // `count` conta linhas distintas; a soma das quantidades vive em
    // `totais.quantidade_total` — é ela que prova o "incrementa sem duplicar".
    await waitFor(() => expect(result.current.totais.quantidade_total).toBe(3));
    expect(result.current.itens).toHaveLength(1);
    expect(result.current.count).toBe(1);

    const buffer = await readCartBuffer();
    expect(buffer).toHaveLength(1);
    expect(buffer[0]).toMatchObject({ produto_id: 764, quantidade_produto_id: 10, quantidade: 3, title: 'Adesivo Aranha' });
    expect(buffer[0].embalagens).toHaveLength(2);
    expect(mockAddItem).not.toHaveBeenCalled(); // convidado não bate na API
  });

  it('troca a embalagem da linha (pkgIndex e id)', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 1 });
    });
    await act(async () => {
      await result.current.setEmbalagem(764, 11);
    });

    await waitFor(() => expect(result.current.itens[0]?.quantidade_produto_id).toBe(11));
    expect(result.current.subtotal).toBeCloseTo(2.9);
  });

  it('ajusta a quantidade da linha', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 1 });
    });
    await act(async () => {
      await result.current.setQty(764, 4);
    });

    await waitFor(() => expect(result.current.totais.quantidade_total).toBe(4));
    expect(result.current.count).toBe(1);
    expect((await readCartBuffer())[0].quantidade).toBe(4);
  });

  it('remove a linha e limpa o buffer', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 1 });
    });
    await act(async () => {
      await result.current.remove(764);
    });

    await waitFor(() => expect(result.current.itens).toHaveLength(0));
    expect(await readCartBuffer()).toHaveLength(0);
  });

  it('limpa o carrinho inteiro', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 2 });
    });
    await act(async () => {
      await result.current.clear();
    });

    await waitFor(() => expect(result.current.itens).toHaveLength(0));
    expect(await readCartBuffer()).toHaveLength(0);
  });

  it('replaceAll substitui o carrinho por N linhas de uma vez, sem bater na API', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 1 });
    });
    await act(async () => {
      await result.current.replaceAll([{ product: aranha, quantidade_produto_id: 11, quantidade: 5 }]);
    });

    // Espera o CONTEÚDO final (não só length: `add` e `replaceAll` deixam length 1,
    // então esperar só por length resolveria cedo, no estado do `add` — flake).
    await waitFor(() =>
      expect(result.current.itens[0]).toMatchObject({ produto_id: 764, quantidade_produto_id: 11, qty: 5 }),
    );
    expect(result.current.itens).toHaveLength(1);
    expect(mockSyncCart).not.toHaveBeenCalled(); // convidado não bate na API
  });
});

describe('useCart — Cliente (servidor)', () => {
  const serverCart: ApiCartResponse = {
    id: 1,
    status: 'aberto',
    updated_at: null,
    itens: [
      {
        produto: {
          id: 764,
          title: 'Adesivo Aranha',
          categoria_id: 1,
          fotos: [{ id: 1, url: 'https://img/764.png' }],
          quantidades: [
            { id: 10, price: 24.9, prev_price: 29, quantidade: 10, label: 'Embalagem c/ 10' },
            { id: 11, price: 2.9, quantidade: 1, label: 'Unidade' },
          ],
        },
        quantidade: 3,
        embalagem: { id: 10, price: 24.9, prev_price: 29, quantidade: 10, label: 'Embalagem c/ 10' },
        alteracao: null,
      },
    ],
    totais: { itens_count: 1, quantidade_total: 3, subtotal: 74.7 },
    tem_alteracoes: false,
  };

  it('adiciona otimista e envia a quantidade total (set) ao servidor', async () => {
    mockAuthed = true;
    mockGetCart.mockResolvedValue({ ...serverCart, itens: [] });
    mockAddItem.mockResolvedValue(serverCart);

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 3 });
    });

    expect(mockAddItem).toHaveBeenCalledWith({ produto_id: 764, quantidade_produto_id: 10, quantidade: 3 });
    await waitFor(() => expect(result.current.itens[0]?.qty).toBe(3));
  });

  it('replaceAll envia todas as linhas em 1 request via syncCart (não N add sequenciais)', async () => {
    mockAuthed = true;
    mockGetCart.mockResolvedValue({ ...serverCart, itens: [] });
    mockSyncCart.mockResolvedValue(serverCart);

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.replaceAll([{ product: aranha, quantidade_produto_id: 10, quantidade: 3 }]);
    });

    expect(mockSyncCart).toHaveBeenCalledTimes(1);
    expect(mockSyncCart).toHaveBeenCalledWith({
      itens: [{ produto_id: 764, quantidade_produto_id: 10, quantidade: 3 }],
    });
    expect(mockAddItem).not.toHaveBeenCalled();
    await waitFor(() => expect(result.current.itens[0]?.qty).toBe(3));
  });
});

describe('useCart — cupom logado (servidor autoritativo)', () => {
  const itemAranha = {
    produto: {
      id: 764,
      title: 'Adesivo Aranha',
      categoria_id: 1,
      fotos: [{ id: 1, url: 'https://img/764.png' }],
      quantidades: [
        { id: 10, price: 24.9, prev_price: 29, quantidade: 10, label: 'Embalagem c/ 10' },
        { id: 11, price: 2.9, quantidade: 1, label: 'Unidade' },
      ],
    },
    quantidade: 3,
    embalagem: { id: 10, price: 24.9, prev_price: 29, quantidade: 10, label: 'Embalagem c/ 10' },
    alteracao: null,
  };
  const semCupom: ApiCartResponse = {
    id: 1,
    status: 'aberto',
    updated_at: null,
    itens: [itemAranha],
    totais: { itens_count: 1, quantidade_total: 3, subtotal: 74.7, economia: 12.3, desconto: 0, total: 74.7 },
    cupom: null,
    tem_alteracoes: false,
  };
  const comCupom: ApiCartResponse = {
    ...semCupom,
    totais: { ...semCupom.totais, desconto: 7.47, total: 67.23 },
    cupom: { codigo: 'DESC10', tipo: 'percent' },
  };

  it('U6 aplica: resposta do servidor vira cupom + totais (sem otimismo)', async () => {
    mockAuthed = true;
    mockGetCart.mockResolvedValue(semCupom);
    mockApplyCoupon.mockResolvedValue(comCupom);

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.applyCoupon('desc10');
    });

    expect(mockApplyCoupon).toHaveBeenCalledWith('desc10');
    await waitFor(() => expect(result.current.cupom?.codigo).toBe('DESC10'));
    expect(result.current.totais.desconto).toBeCloseTo(7.47);
    expect(result.current.totais.total).toBeCloseTo(67.23);
    expect(result.current.couponError).toBeNull();
  });

  it('U7 422: couponError com a mensagem do caso, carrinho intacto', async () => {
    mockAuthed = true;
    mockGetCart.mockResolvedValue(semCupom);
    mockApplyCoupon.mockRejectedValue(
      new AxiosError('min', '422', undefined, undefined, {
        status: 422,
        data: { code: 'CUPOM_ABAIXO_MINIMO' },
      } as never),
    );

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.applyCoupon('DESC10');
    });

    await waitFor(() => expect(result.current.couponError).toMatch(/valor mínimo/i));
    expect(result.current.cupom).toBeNull();
    expect(result.current.totais.desconto).toBe(0);
    expect(result.current.totais.total).toBeCloseTo(74.7);
  });

  it('U8 remove: DELETE zera cupom e desconto', async () => {
    mockAuthed = true;
    mockGetCart.mockResolvedValue(comCupom);
    mockRemoveCoupon.mockResolvedValue(semCupom);

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.cupom?.codigo).toBe('DESC10'));

    await act(async () => {
      await result.current.removeCoupon();
    });

    expect(mockRemoveCoupon).toHaveBeenCalled();
    await waitFor(() => expect(result.current.cupom).toBeNull());
    expect(result.current.totais.desconto).toBe(0);
  });

  it('U12 couponPending: true durante a mutação, false depois', async () => {
    mockAuthed = true;
    mockGetCart.mockResolvedValue(semCupom);
    let resolveApply: (v: ApiCartResponse) => void = () => {};
    mockApplyCoupon.mockReturnValue(new Promise<ApiCartResponse>((r) => (resolveApply = r)));

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    let applyPromise: Promise<void>;
    await act(async () => {
      applyPromise = result.current.applyCoupon('DESC10');
    });
    await waitFor(() => expect(result.current.couponPending).toBe(true));

    await act(async () => {
      resolveApply(comCupom);
      await applyPromise;
    });
    await waitFor(() => expect(result.current.couponPending).toBe(false));
  });
});

describe('useCart — cupom convidado (preview via validacoes)', () => {
  async function addOneItem(result: { current: ReturnType<typeof useCart> }) {
    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade: 1 });
    });
  }

  it('U9 preview: grava no store e o desconto reflete nos totais', async () => {
    mockValidateCart.mockResolvedValue({
      code: 'CART_VALIDATION_OK',
      items: [],
      subtotal: 24.9,
      desconto: 2.49,
      total: 22.41,
      cupom_erro: null,
    });

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));
    await addOneItem(result);

    await act(async () => {
      await result.current.applyCoupon('DESC10');
    });

    expect(mockValidateCart).toHaveBeenCalledWith({
      produtos: [{ id: 764, quantidade: 1, quantidade_produto: { id: 10 } }],
      cupom_codigo: 'DESC10',
    });
    await waitFor(() => expect(result.current.cupom?.codigo).toBe('DESC10'));
    expect(result.current.totais.desconto).toBeCloseTo(2.49);
    expect(await readGuestCupom()).toBe('DESC10');
  });

  it('carrinho vazio: barra antes do validacoes com msg clara', async () => {
    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));

    await act(async () => {
      await result.current.applyCoupon('DESC10');
    });

    await waitFor(() => expect(result.current.couponError).toMatch(/adicione itens/i));
    expect(mockValidateCart).not.toHaveBeenCalled();
    expect(result.current.cupom).toBeNull();
  });

  it('U10 exige-login: couponError e NÃO grava no store', async () => {
    mockValidateCart.mockResolvedValue({
      code: 'CART_VALIDATION_OK',
      items: [],
      subtotal: 24.9,
      desconto: 0,
      total: 24.9,
      cupom_erro: 'CUPOM_EXIGE_LOGIN',
    });

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));
    await addOneItem(result);

    await act(async () => {
      await result.current.applyCoupon('SOCLIENTE');
    });

    await waitFor(() => expect(result.current.couponError).toMatch(/login/i));
    expect(result.current.cupom).toBeNull();
    expect(await readGuestCupom()).toBeNull();
  });

  it('U11 remove: limpa o store e zera o desconto', async () => {
    await writeGuestCupom('DESC10');
    mockValidateCart.mockResolvedValue({
      code: 'CART_VALIDATION_OK',
      items: [],
      subtotal: 24.9,
      desconto: 2.49,
      total: 22.41,
      cupom_erro: null,
    });

    const { result } = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(result.current.isLoading).toBe(false));
    await addOneItem(result);
    await act(async () => {
      await result.current.applyCoupon('DESC10');
    });
    await waitFor(() => expect(result.current.cupom?.codigo).toBe('DESC10'));

    await act(async () => {
      await result.current.removeCoupon();
    });

    await waitFor(() => expect(result.current.cupom).toBeNull());
    expect(result.current.totais.desconto).toBe(0);
    expect(await readGuestCupom()).toBeNull();
  });
});

describe('useCart — brinde do convidado (preview via validacoes)', () => {
  const grampo = {
    id: 98,
    title: 'Grampo 8/6',
    categoria_id: 1,
    status: 'ativo',
    fotos: [],
    quantidades: [{ id: 5, label: 'Embalagem', price: 10, prev_price: null, quantidade: 1, quantidade_tipo_id: 1 }],
  };

  const okPreview = (over: Record<string, unknown> = {}) => ({
    code: 'CART_VALIDATION_OK',
    items: [],
    subtotal: 50,
    desconto: 0,
    total: 50,
    cupom_erro: null,
    brinde: { brinde_id: 1, nome: 'Compre e ganhe', produto: grampo, quantidade: 1 },
    proximo_brinde: { brinde_id: 2, nome: 'Meta', produto: grampo, quantidade: 1, meta: 100, falta: 50 },
    ...over,
  });

  beforeEach(() => jest.useFakeTimers());
  afterEach(() => jest.useRealTimers());

  async function addAranha(result: { current: ReturnType<typeof useCart> }, quantidade = 1) {
    await act(async () => {
      await result.current.add({ product: aranha, quantidade_produto_id: 10, quantidade });
    });
  }

  /** Assenta o debounce do preview e drena as promises. */
  async function settle() {
    // 1ª volta assenta o debounce; as seguintes drenam o fetch (device_id + POST).
    for (const ms of [450, 0, 0]) {
      await act(async () => {
        await jest.advanceTimersByTimeAsync(ms);
      });
    }
  }

  async function mount() {
    const hook = renderHook(() => useCart(), { wrapper });
    await waitFor(() => expect(hook.result.current.isLoading).toBe(false));
    return hook;
  }

  it('ao adicionar, popula ganho e progresso a partir do preview', async () => {
    mockValidateCart.mockResolvedValue(okPreview());
    const { result } = await mount();
    await addAranha(result, 2);
    await settle();

    expect(result.current.brinde.ganho?.brindeId).toBe(1);
    expect(result.current.brinde.ganho?.product.title).toBe('Grampo 8/6');
    expect(result.current.brinde.progresso?.ratio).toBeCloseTo(0.5);
    expect(mockValidateCart).toHaveBeenCalledWith(
      expect.objectContaining({ produtos: [{ id: 764, quantidade: 2, quantidade_produto: { id: 10 } }] }),
    );
  });

  it('linha que o servidor devolve morta sai do carrinho e do buffer', async () => {
    await writeCartBuffer([
      { produto_id: 764, quantidade_produto_id: 10, quantidade: 1, title: 'Adesivo Aranha', label: 'Embalagem c/ 10', price: 24.9, embalagens: [] },
    ]);
    mockValidateCart.mockResolvedValue(
      okPreview({ items: [{ produto_id: 764, resolved_quantidade: null }] }),
    );
    const { result } = await mount();
    await settle();

    await waitFor(() => expect(result.current.itens).toHaveLength(0));
    expect(await readCartBuffer()).toHaveLength(0);
  });

  it('cold start: itens do buffer aparecem sem esperar o preview (pendente)', async () => {
    await writeCartBuffer([
      { produto_id: 764, quantidade_produto_id: 10, quantidade: 1, title: 'Adesivo Aranha', label: 'Embalagem c/ 10', price: 24.9, embalagens: [] },
    ]);
    mockValidateCart.mockReturnValue(new Promise(() => {}));
    const { result } = await mount();
    await settle();

    expect(result.current.itens).toHaveLength(1);
    expect(mockValidateCart).toHaveBeenCalledTimes(1);
    expect(result.current.brinde).toEqual({ ganho: null, progresso: null, jaGanhoNoMes: null });
  });

  it('falha do preview não quebra o carrinho: brinde vazio, itens mantidos', async () => {
    mockValidateCart.mockRejectedValue(new Error('network'));
    const { result } = await mount();
    await addAranha(result);
    await settle();

    expect(mockValidateCart).toHaveBeenCalled();
    expect(result.current.itens).toHaveLength(1);
    expect(result.current.brinde).toEqual({ ganho: null, progresso: null, jaGanhoNoMes: null });
  });

  it('debounce: vários toques no stepper viram 1 POST', async () => {
    mockValidateCart.mockResolvedValue(okPreview());
    const { result } = await mount();
    await addAranha(result);
    for (const q of [2, 3, 4, 5]) {
      await act(async () => {
        await result.current.setQty(764, q);
      });
      await act(async () => {
        await jest.advanceTimersByTimeAsync(100);
      });
    }
    await settle();

    expect(mockValidateCart).toHaveBeenCalledTimes(1);
    expect(mockValidateCart).toHaveBeenCalledWith(
      expect.objectContaining({ produtos: [{ id: 764, quantidade: 5, quantidade_produto: { id: 10 } }] }),
    );
  });

  it('cesta mudou: mantém o brinde anterior até o novo chegar; erro do novo → vazio', async () => {
    let rejectNew!: (e: Error) => void;
    mockValidateCart.mockResolvedValueOnce(okPreview());
    mockValidateCart.mockReturnValueOnce(new Promise((_, rej) => (rejectNew = rej)));
    const { result } = await mount();
    await addAranha(result);
    await settle();
    expect(result.current.brinde.ganho?.brindeId).toBe(1);

    await act(async () => {
      await result.current.setQty(764, 9);
    });
    await settle();
    expect(mockValidateCart).toHaveBeenCalledTimes(2);
    expect(result.current.brinde.ganho?.brindeId).toBe(1); // placeholder

    await act(async () => {
      rejectNew(new Error('network'));
    });
    await settle();
    expect(result.current.brinde).toEqual({ ganho: null, progresso: null, jaGanhoNoMes: null });
  });

  it('cupom com cupom_erro no preview zera o desconto', async () => {
    await writeGuestCupom('VENCIDO');
    mockValidateCart.mockResolvedValue(okPreview({ desconto: 5, cupom_erro: 'CUPOM_EXPIRADO' }));
    const { result } = await mount();
    await addAranha(result);
    await settle();

    expect(result.current.cupom?.codigo).toBe('VENCIDO');
    expect(result.current.totais.desconto).toBe(0);
  });

  it('applyCoupon semeia o preview: sem 2º POST depois do debounce', async () => {
    mockValidateCart.mockResolvedValue(okPreview({ desconto: 5 }));
    const { result } = await mount();
    await addAranha(result);
    await settle();
    mockValidateCart.mockClear();

    await act(async () => {
      await result.current.applyCoupon('DESC5');
    });
    await settle();

    expect(mockValidateCart).toHaveBeenCalledTimes(1);
    expect(result.current.totais.desconto).toBe(5);
  });
});

describe('merge no login', () => {
  it('funde o buffer via syncCart e zera o buffer', async () => {
    const buffer: GuestCartLine[] = [
      {
        produto_id: 764,
        quantidade_produto_id: 10,
        quantidade: 2,
        title: 'Adesivo Aranha',
        label: 'Embalagem c/ 10',
        price: 24.9,
        embalagens: [{ id: 10, label: 'Embalagem c/ 10', price: 24.9 }],
      },
    ];
    await writeCartBuffer(buffer);

    mockLoginCliente.mockResolvedValue({ user: { id: 1 }, token: 't', refreshToken: 'r' });
    mockSyncCart.mockResolvedValue({});

    const { result } = renderHook(() => useLoginCliente(), { wrapper });
    await act(async () => {
      await result.current.mutateAsync({ email: 'a@b.c', senha: 'x' } as never);
    });

    expect(mockSyncCart).toHaveBeenCalledWith({
      itens: [{ produto_id: 764, quantidade_produto_id: 10, quantidade: 2 }],
    });
    expect(await readCartBuffer()).toHaveLength(0);
  });

  it('U13 migra o cupom do store: syncCart com cupom_codigo e limpa os dois stores', async () => {
    const buffer: GuestCartLine[] = [
      {
        produto_id: 764,
        quantidade_produto_id: 10,
        quantidade: 2,
        title: 'Adesivo Aranha',
        label: 'Embalagem c/ 10',
        price: 24.9,
        embalagens: [{ id: 10, label: 'Embalagem c/ 10', price: 24.9 }],
      },
    ];
    await writeCartBuffer(buffer);
    await writeGuestCupom('DESC10');

    mockLoginCliente.mockResolvedValue({ user: { id: 1 }, token: 't', refreshToken: 'r' });
    mockSyncCart.mockResolvedValue({});

    const { result } = renderHook(() => useLoginCliente(), { wrapper });
    await act(async () => {
      await result.current.mutateAsync({ email: 'a@b.c', senha: 'x' } as never);
    });

    expect(mockSyncCart).toHaveBeenCalledWith({
      itens: [{ produto_id: 764, quantidade_produto_id: 10, quantidade: 2 }],
      cupom_codigo: 'DESC10',
    });
    expect(await readCartBuffer()).toHaveLength(0);
    expect(await readGuestCupom()).toBeNull();
  });
});
