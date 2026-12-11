/**
 * `useBrindeVista` / `brindeCartSignature` — telemetria de vista do brinde (#90).
 * Conjunto travado (e–e.4): dedupe por assinatura de carrinho (1 vista por
 * brinde_id na janela), reset ao trocar de cesta, brinde_ids distintos disparando
 * vistas distintas e device_id resolvido no payload. Mocka o service (não o axios),
 * espelha `modules/recommendations/__tests__`.
 */
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useBrindeVista, __resetBrindeVista } from '../logic/useBrindeVista';
import { brindeCartSignature } from '../logic/signature';

const mockGetDeviceId = jest.fn();
jest.mock('@/lib/deviceId', () => ({
  getDeviceId: (...a: unknown[]) => mockGetDeviceId(...a),
}));

const mockPostBrindeImpressao = jest.fn();
jest.mock('../services/brinde', () => ({
  postBrindeImpressao: (...a: unknown[]) => mockPostBrindeImpressao(...a),
}));

beforeEach(() => {
  jest.clearAllMocks();
  mockGetDeviceId.mockResolvedValue('dev-1');
  __resetBrindeVista();
});

/** Monta o hook e espera o device_id resolver (getDeviceId → setState). */
async function renderReady(signature: string) {
  const rendered = renderHook(({ sig }: { sig: string }) => useBrindeVista(sig), {
    initialProps: { sig: signature },
  });
  await waitFor(() => expect(mockGetDeviceId).toHaveBeenCalled());
  await act(async () => {}); // flush o setState do device_id
  return rendered;
}

describe('brindeCartSignature (puro)', () => {
  it('é estável independente da ordem dos ids', () => {
    expect(brindeCartSignature([{ produto_id: 7 }, { produto_id: 3 }])).toBe(
      brindeCartSignature([{ produto_id: 3 }, { produto_id: 7 }]),
    );
  });
});

describe('useBrindeVista', () => {
  it('e. dispara vista 1x por brinde_id por assinatura (dedupe)', async () => {
    const { result } = await renderReady('S1');

    act(() => {
      result.current.reportView(7);
      result.current.reportView(7);
      result.current.reportView(7);
    });

    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(1);
    expect(mockPostBrindeImpressao).toHaveBeenCalledWith({ brinde_id: 7, device_id: 'dev-1' });
  });

  it('e.2 assinatura de carrinho muda → nova vista permitida', async () => {
    const { result, rerender } = await renderReady('S1');
    act(() => result.current.reportView(7));
    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(1);

    rerender({ sig: 'S2' });
    act(() => result.current.reportView(7));
    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(2);
  });

  it('e.3 brinde_ids distintos disparam vistas distintas (barra + linha ganha)', async () => {
    const { result } = await renderReady('S1');

    act(() => {
      result.current.reportView(7);
      result.current.reportView(9);
    });

    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(2);
  });

  it('e.4 inclui o device_id resolvido no payload', async () => {
    mockGetDeviceId.mockResolvedValue('dev-xyz');
    const { result } = await renderReady('S1');

    act(() => result.current.reportView(7));

    expect(mockPostBrindeImpressao).toHaveBeenCalledWith({ brinde_id: 7, device_id: 'dev-xyz' });
  });

  it('não dispara (nem marca visto) antes do device_id resolver', async () => {
    const rendered = renderHook(({ sig }: { sig: string }) => useBrindeVista(sig), {
      initialProps: { sig: 'S1' },
    });

    // device_id ainda não resolveu → sem post e sem consumir o dedupe.
    act(() => rendered.result.current.reportView(7));
    expect(mockPostBrindeImpressao).not.toHaveBeenCalled();

    await act(async () => {}); // device_id resolve
    act(() => rendered.result.current.reportView(7));
    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(1);
    expect(mockPostBrindeImpressao).toHaveBeenCalledWith({ brinde_id: 7, device_id: 'dev-1' });
  });

  it('dedupe é compartilhado entre instâncias (carrinho ↔ revisão)', async () => {
    const carrinho = await renderReady('S1');
    act(() => carrinho.result.current.reportView(7));
    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(1);

    // Segunda tela, mesma cesta: a mesma linha ganha não re-conta.
    const revisao = await renderReady('S1');
    act(() => revisao.result.current.reportView(7));
    expect(mockPostBrindeImpressao).toHaveBeenCalledTimes(1);
  });
});
