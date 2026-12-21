import { act, renderHook } from '@testing-library/react-native';

import { useGoogleLogin } from '@/modules/auth';
import { identidadeSocialPendente } from '@/modules/auth/logic/identidadeSocial';

const mockLoginSocial = jest.fn();
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ loginSocial: mockLoginSocial }),
}));

const mockObterIdToken = jest.fn();
jest.mock('@/services/googleSignIn', () => ({
  obterIdTokenGoogle: () => mockObterIdToken(),
}));

const mockReplace = jest.fn();
const mockPush = jest.fn();
const mockBack = jest.fn();
const mockCanGoBack = jest.fn(() => false);
jest.mock('expo-router', () => ({
  router: {
    replace: (...args: unknown[]) => mockReplace(...args),
    push: (...args: unknown[]) => mockPush(...args),
    back: () => mockBack(),
    canGoBack: () => mockCanGoBack(),
  },
}));

beforeEach(() => {
  mockLoginSocial.mockReset();
  mockObterIdToken.mockReset();
  mockReplace.mockReset();
  mockBack.mockReset();
  mockCanGoBack.mockReset().mockReturnValue(false);
});

async function entrar() {
  const hook = renderHook(() => useGoogleLogin());
  await act(async () => {
    await hook.result.current.entrar();
  });
  return hook.result;
}

describe('useGoogleLogin', () => {
  it('com Conta social: manda o ID token e navega para as tabs', async () => {
    mockObterIdToken.mockResolvedValue('jwt');
    mockLoginSocial.mockResolvedValue({ status: 'sessao', session: {} });

    const result = await entrar();

    expect(mockLoginSocial).toHaveBeenCalledWith({ provedor: 'google', id_token: 'jwt' });
    expect(mockReplace).toHaveBeenCalledWith('/(tabs)');
    expect(result.current.error).toBeNull();
    expect(result.current.isLoading).toBe(false);
  });

  it('1º uso: mostra a mensagem de confirmação por e-mail e fica na tela', async () => {
    mockObterIdToken.mockResolvedValue('jwt');
    mockLoginSocial.mockResolvedValue({ status: 'confirmacao_pendente', message: 'Se houver uma conta…' });

    const result = await entrar();

    expect(result.current.info).toBe('Se houver uma conta…');
    expect(mockReplace).not.toHaveBeenCalled();
  });

  it('cancelar o seletor do Google não chama a API nem mostra erro', async () => {
    mockObterIdToken.mockResolvedValue(null);

    const result = await entrar();

    expect(mockLoginSocial).not.toHaveBeenCalled();
    expect(result.current.error).toBeNull();
    expect(result.current.info).toBeNull();
  });

  it('erro da API (ex.: 429) vira a mensagem do servidor', async () => {
    mockObterIdToken.mockResolvedValue('jwt');
    mockLoginSocial.mockRejectedValue({
      response: { status: 429, data: { message: 'Muitas tentativas. Aguarde um minuto e tente novamente.' } },
    });

    const result = await entrar();

    expect(result.current.error).toBe('Muitas tentativas. Aguarde um minuto e tente novamente.');
  });

  it('falha do sign-in nativo sem mensagem cai no texto padrão', async () => {
    mockObterIdToken.mockRejectedValue({ code: '10' });

    const result = await entrar();

    expect(result.current.error).toBe('Não foi possível entrar com o Google. Tente novamente.');
  });
});

describe('e-mail sem cadastro (cadastro com aprovação)', () => {
  it('guarda a credencial só na memória e abre o cadastro da loja', async () => {
    mockObterIdToken.mockResolvedValue('id-token-google');
    mockLoginSocial.mockResolvedValue({ status: 'cadastro_necessario', email: 'nina@example.test', nome: 'Nina Souza' });

    const result = await entrar();

    expect(mockPush).toHaveBeenCalledWith('/cadastro');
    expect(identidadeSocialPendente()).toEqual({
      provedor: 'google',
      id_token: 'id-token-google',
      email: 'nina@example.test',
      nome: 'Nina Souza',
    });
    expect(result.current.error).toBeNull();
  });
});
