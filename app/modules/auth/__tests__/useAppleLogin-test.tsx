import { act, renderHook, waitFor } from '@testing-library/react-native';

import { useAppleLogin } from '@/modules/auth';

const mockLoginSocial = jest.fn();
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ loginSocial: mockLoginSocial }),
}));

const mockObterCredencial = jest.fn();
const mockDisponivel = jest.fn();
jest.mock('@/services/appleSignIn', () => ({
  obterCredencialApple: () => mockObterCredencial(),
  appleDisponivel: () => mockDisponivel(),
}));

const mockReplace = jest.fn();
jest.mock('expo-router', () => ({
  router: { replace: (...args: unknown[]) => mockReplace(...args), back: jest.fn(), canGoBack: () => false },
}));

beforeEach(() => {
  mockLoginSocial.mockReset();
  mockObterCredencial.mockReset();
  mockDisponivel.mockReset().mockResolvedValue(true);
  mockReplace.mockReset();
});

async function entrar() {
  const hook = renderHook(() => useAppleLogin());
  await act(async () => {
    await hook.result.current.entrar();
  });
  return hook.result;
}

describe('useAppleLogin', () => {
  it('disponivel reflete o aparelho (botão só no iOS com suporte)', async () => {
    const sim = renderHook(() => useAppleLogin());
    await waitFor(() => expect(sim.result.current.disponivel).toBe(true));

    mockDisponivel.mockResolvedValue(false);
    const nao = renderHook(() => useAppleLogin());
    await act(async () => undefined);
    expect(nao.result.current.disponivel).toBe(false);
  });

  it('manda identityToken e authorization_code e navega para as tabs', async () => {
    mockObterCredencial.mockResolvedValue({ idToken: 'jwt', authorizationCode: 'code' });
    mockLoginSocial.mockResolvedValue({ status: 'sessao', session: {} });

    const result = await entrar();

    expect(mockLoginSocial).toHaveBeenCalledWith({ provedor: 'apple', id_token: 'jwt', authorization_code: 'code' });
    expect(mockReplace).toHaveBeenCalledWith('/(tabs)');
    expect(result.current.error).toBeNull();
  });

  it('sem authorizationCode não manda o campo', async () => {
    mockObterCredencial.mockResolvedValue({ idToken: 'jwt', authorizationCode: null });
    mockLoginSocial.mockResolvedValue({ status: 'sessao', session: {} });

    await entrar();

    expect(mockLoginSocial).toHaveBeenCalledWith({ provedor: 'apple', id_token: 'jwt' });
  });

  it('1º uso (ou e-mail ocultado): mostra a mensagem da API e fica na tela', async () => {
    mockObterCredencial.mockResolvedValue({ idToken: 'jwt', authorizationCode: 'code' });
    mockLoginSocial.mockResolvedValue({ status: 'confirmacao_pendente', message: 'Compartilhar meu e-mail…' });

    const result = await entrar();

    expect(result.current.info).toBe('Compartilhar meu e-mail…');
    expect(mockReplace).not.toHaveBeenCalled();
  });

  it('cancelar a folha da Apple não chama a API', async () => {
    mockObterCredencial.mockResolvedValue(null);

    const result = await entrar();

    expect(mockLoginSocial).not.toHaveBeenCalled();
    expect(result.current.error).toBeNull();
  });

  it('falha sem mensagem cai no texto padrão da Apple', async () => {
    mockObterCredencial.mockRejectedValue({ code: 'ERR_REQUEST_FAILED' });

    const result = await entrar();

    expect(result.current.error).toBe('Não foi possível entrar com a Apple. Tente novamente.');
  });
});
