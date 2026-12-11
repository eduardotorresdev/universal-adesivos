import { excluirConta } from '@/services/customer';

// `excluirConta` toca duas fronteiras: o cliente HTTP autenticado (`api.delete`) e a
// sessão local (`clearSession`). Mockamos as duas.
const mockDelete = jest.fn();
jest.mock('@/services/api', () => ({
  api: { delete: (...args: unknown[]) => mockDelete(...args) },
  rawApi: {},
}));

const mockClearSession = jest.fn();
const mockGetAccessToken = jest.fn();
jest.mock('@/lib/session', () => ({
  getAccessToken: () => mockGetAccessToken(),
  clearSession: () => mockClearSession(),
}));

beforeEach(() => {
  mockDelete.mockReset();
  mockClearSession.mockReset().mockResolvedValue(undefined);
  mockGetAccessToken.mockReset().mockResolvedValue('token-valido');
});

describe('excluirConta', () => {
  it('exclui o perfil na API, limpa a sessão local e devolve a mensagem', async () => {
    mockDelete.mockResolvedValue({ data: { message: 'Conta excluída.' } });

    const result = await excluirConta();

    expect(mockDelete).toHaveBeenCalledWith('/api/perfis');
    expect(mockClearSession).toHaveBeenCalledTimes(1);
    expect(result).toEqual({ message: 'Conta excluída.' });
  });

  it('não revoga sessões à parte: a única chamada é o DELETE do perfil', async () => {
    mockDelete.mockResolvedValue({ data: { message: 'ok' } });

    await excluirConta();

    expect(mockDelete).toHaveBeenCalledTimes(1);
    expect(mockDelete).not.toHaveBeenCalledWith('/api/clientes/sessoes');
  });

  it('se a API falhar, mantém a sessão local (a conta segue existindo)', async () => {
    mockDelete.mockRejectedValue(new Error('rede caiu'));

    await expect(excluirConta()).rejects.toThrow('rede caiu');
    expect(mockClearSession).not.toHaveBeenCalled();
  });

  it('nova tentativa após resposta perdida: o 401 derrubou a sessão, então a conta já foi excluída', async () => {
    // O interceptor do `api` tenta o refresh (revogado), limpa a sessão e rejeita.
    mockDelete.mockRejectedValue(new Error('Unauthenticated.'));
    mockGetAccessToken.mockResolvedValue(null);

    await expect(excluirConta()).resolves.toEqual({ message: 'Conta excluída com sucesso' });
  });
});
