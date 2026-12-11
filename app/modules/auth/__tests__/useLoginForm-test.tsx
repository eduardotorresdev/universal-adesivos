import { act, renderHook } from '@testing-library/react-native';

import { useLoginForm } from '@/modules/auth';

const mockLogin = jest.fn();
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ login: mockLogin }),
}));

const mockReplace = jest.fn();
const mockBack = jest.fn();
const mockCanGoBack = jest.fn(() => false);
jest.mock('expo-router', () => ({
  router: {
    replace: (...args: unknown[]) => mockReplace(...args),
    back: () => mockBack(),
    canGoBack: () => mockCanGoBack(),
  },
}));

beforeEach(() => {
  mockLogin.mockReset();
  mockReplace.mockReset();
  mockBack.mockReset();
  mockCanGoBack.mockReset().mockReturnValue(false);
});

describe('useLoginForm', () => {
  it('exige e-mail e senha (não chama login)', async () => {
    const { result } = renderHook(() => useLoginForm());

    await act(async () => {
      await result.current.submit();
    });

    expect(result.current.fieldErrors.email).toBeTruthy();
    expect(result.current.fieldErrors.senha).toBeTruthy();
    expect(mockLogin).not.toHaveBeenCalled();
  });

  it('valida formato de e-mail e tamanho mínimo de senha', async () => {
    const { result } = renderHook(() => useLoginForm());

    act(() => {
      result.current.setEmail('invalido');
      result.current.setSenha('123');
    });
    await act(async () => {
      await result.current.submit();
    });

    expect(result.current.fieldErrors.email).toContain('inválido');
    expect(result.current.fieldErrors.senha).toContain('caracteres');
    expect(mockLogin).not.toHaveBeenCalled();
  });

  it('submit válido chama login e navega para as tabs', async () => {
    mockLogin.mockResolvedValue(undefined);
    const { result } = renderHook(() => useLoginForm());

    act(() => {
      result.current.setEmail('cliente@example.test');
      result.current.setSenha('password');
    });
    await act(async () => {
      await result.current.submit();
    });

    expect(mockLogin).toHaveBeenCalledWith({ email: 'cliente@example.test', senha: 'password' });
    expect(mockReplace).toHaveBeenCalledWith('/(tabs)');
    expect(result.current.error).toBeNull();
    expect(result.current.isSubmitting).toBe(false);
  });

  it('aberto a partir de outra tela (ex.: Pedidos), volta para ela após entrar', async () => {
    mockLogin.mockResolvedValue(undefined);
    mockCanGoBack.mockReturnValue(true);
    const { result } = renderHook(() => useLoginForm());

    act(() => {
      result.current.setEmail('cliente@example.test');
      result.current.setSenha('password');
    });
    await act(async () => {
      await result.current.submit();
    });

    expect(mockBack).toHaveBeenCalled();
    expect(mockReplace).not.toHaveBeenCalled();
  });

  it('erro da API (400) é exposto e não navega', async () => {
    mockLogin.mockRejectedValue({
      response: { data: { message: 'E-mail ou senha inválidos' } },
    });
    const { result } = renderHook(() => useLoginForm());

    act(() => {
      result.current.setEmail('cliente@example.test');
      result.current.setSenha('password');
    });
    await act(async () => {
      await result.current.submit();
    });

    expect(result.current.error).toBe('E-mail ou senha inválidos');
    expect(mockReplace).not.toHaveBeenCalled();
    expect(result.current.isSubmitting).toBe(false);
  });

  it('limite de tentativas (429) mostra a mensagem do servidor', async () => {
    mockLogin.mockRejectedValue({
      response: { status: 429, data: { message: 'Muitas tentativas. Aguarde um minuto e tente novamente.' } },
    });
    const { result } = renderHook(() => useLoginForm());

    act(() => {
      result.current.setEmail('cliente@example.test');
      result.current.setSenha('password');
    });
    await act(async () => {
      await result.current.submit();
    });

    expect(result.current.error).toBe('Muitas tentativas. Aguarde um minuto e tente novamente.');
    expect(mockReplace).not.toHaveBeenCalled();
  });

  it('digitar no campo limpa o erro daquele campo', async () => {
    const { result } = renderHook(() => useLoginForm());

    await act(async () => {
      await result.current.submit();
    });
    expect(result.current.fieldErrors.email).toBeTruthy();

    act(() => result.current.setEmail('c@x.com'));
    expect(result.current.fieldErrors.email).toBeUndefined();
  });
});
