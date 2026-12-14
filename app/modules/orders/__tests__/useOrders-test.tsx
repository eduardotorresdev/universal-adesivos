/**
 * Hooks do módulo pedidos — logic testada em isolamento (service mockado).
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react-native';

import type { ApiPedidoDetalhe, ApiPedidoResumo } from '../types';

const mockGetPedidos = jest.fn();
const mockGetPedido = jest.fn();
jest.mock('../services/pedidos', () => ({
  getPedidos: () => mockGetPedidos(),
  getPedido: (id: number) => mockGetPedido(id),
}));

let mockAuthStatus: 'loading' | 'authenticated' | 'guest' = 'authenticated';
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ status: mockAuthStatus }),
}));

import { useOrderDetail } from '../logic/useOrderDetail';
import { useOrdersList } from '../logic/useOrdersList';
import { useOrdersEmAndamento } from '../logic/useOrdersEmAndamento';

let client: QueryClient;
function wrapper({ children }: { children: React.ReactNode }) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

beforeEach(() => {
  jest.clearAllMocks();
  mockAuthStatus = 'authenticated';
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});

const resumo = (overrides: Partial<ApiPedidoResumo> = {}): ApiPedidoResumo => ({
  id: 100,
  status: 'confirmado',
  status_label: 'Confirmado',
  status_class: 'info',
  valor: 49.8,
  volumes: 2,
  economia: 8.2,
  created_at: '2026-05-28T14:32:00',
  ...overrides,
});

const detalhe = (overrides: Partial<ApiPedidoDetalhe> = {}): ApiPedidoDetalhe => ({
  ...resumo(),
  produtos: [],
  status_eventos: [{ de: null, para: 'confirmado', created_at: '2026-05-28T14:32:00' }],
  ...overrides,
});

describe('useOrdersList', () => {
  it('lista_expoe_pedidos_mapeados_apos_sucesso_da_query', async () => {
    mockGetPedidos.mockResolvedValueOnce([resumo({ id: 1, status_label: 'Confirmado' })]);

    const { result } = renderHook(() => useOrdersList(), { wrapper });

    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.orders).toEqual([expect.objectContaining({ id: 1, statusLabel: 'Confirmado' })]);
    expect(result.current.isEmpty).toBe(false);
  });

  it('lista_sinaliza_empty_quando_api_retorna_vazio', async () => {
    mockGetPedidos.mockResolvedValueOnce([]);

    const { result } = renderHook(() => useOrdersList(), { wrapper });

    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.isEmpty).toBe(true);
  });

  it('lista_de_visitante_nao_busca_e_sinaliza_guest_em_vez_de_erro', async () => {
    mockAuthStatus = 'guest';

    const { result } = renderHook(() => useOrdersList(), { wrapper });

    expect(result.current.isGuest).toBe(true);
    expect(result.current.isLoading).toBe(false);
    expect(result.current.isError).toBe(false);
    expect(result.current.isEmpty).toBe(false);
    expect(mockGetPedidos).not.toHaveBeenCalled();
  });

  it('lista_sinaliza_error_quando_a_query_falha', async () => {
    mockGetPedidos.mockRejectedValueOnce(new Error('network'));

    const { result } = renderHook(() => useOrdersList(), { wrapper });

    await waitFor(() => expect(result.current.isError).toBe(true));
    expect(result.current.isEmpty).toBe(false);
  });
});

describe('useOrderDetail', () => {
  it('detalhe_expoe_pipeline_derivado_do_status_e_eventos', async () => {
    mockGetPedido.mockResolvedValueOnce(
      detalhe({
        status: 'em_separacao',
        status_eventos: [
          { de: null, para: 'confirmado', created_at: '2026-05-28T14:32:00' },
          { de: 'confirmado', para: 'em_separacao', created_at: '2026-05-29T09:00:00' },
        ],
      }),
    );

    const { result } = renderHook(() => useOrderDetail(100), { wrapper });

    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.pipeline?.active).toBe(1);
    expect(mockGetPedido).toHaveBeenCalledWith(100);
  });

  it('detalhe_de_pedido_cancelado_marca_cancelled_no_retorno', async () => {
    mockGetPedido.mockResolvedValueOnce(detalhe({ status: 'cancelado' }));

    const { result } = renderHook(() => useOrderDetail(100), { wrapper });

    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.pipeline?.cancelled).toBe(true);
  });
});

// #110: badge da aba Pedidos.
describe('useOrdersEmAndamento', () => {
  it('conta só os pedidos que não foram entregues nem cancelados', async () => {
    const hoje = new Date().toISOString();
    mockGetPedidos.mockResolvedValue(
      (['confirmado', 'em_separacao', 'separado', 'entregue', 'cancelado'] as const).map((status, i) =>
        resumo({ id: i + 1, status, created_at: hoje }),
      ),
    );
    const { result } = renderHook(() => useOrdersEmAndamento(), { wrapper });
    await waitFor(() => expect(result.current).toBe(3));
  });

  it('não conta pedido em andamento criado há mais de 30 dias (loja não fecha pedidos no CMS)', async () => {
    const dias = (n: number) => new Date(Date.now() - n * 24 * 60 * 60 * 1000).toISOString();
    mockGetPedidos.mockResolvedValue([
      resumo({ id: 1, status: 'confirmado', created_at: dias(29) }),
      resumo({ id: 2, status: 'em_separacao', created_at: dias(31) }),
      resumo({ id: 3, status: 'confirmado', created_at: dias(200) }),
    ]);
    const { result } = renderHook(() => useOrdersEmAndamento(), { wrapper });
    await waitFor(() => expect(mockGetPedidos).toHaveBeenCalled());
    await waitFor(() => expect(result.current).toBe(1));
  });

  it('visitante: 0 e nenhuma busca', () => {
    mockAuthStatus = 'guest';
    const { result } = renderHook(() => useOrdersEmAndamento(), { wrapper });
    expect(result.current).toBe(0);
    expect(mockGetPedidos).not.toHaveBeenCalled();
  });
});

