import { act, renderHook } from '@testing-library/react-native';

import { useAlterarSenhaForm } from '@/modules/conta';

const mockMutateAsync = jest.fn();
jest.mock('@/hooks/useCustomer', () => ({
  useAlterarSenhaCliente: () => ({ mutateAsync: mockMutateAsync, isPending: false, reset: jest.fn() }),
}));

function preencherValido(result: { current: ReturnType<typeof useAlterarSenhaForm> }) {
  act(() => {
    result.current.setField('senha_atual', 'atual123');
    result.current.setField('senha', 'novasenha1');
    result.current.setField('senha_confirmation', 'novasenha1');
  });
}

describe('useAlterarSenhaForm', () => {
  beforeEach(() => mockMutateAsync.mockReset());

  it('422 de senha atual incorreta cai no campo senha_atual', async () => {
    mockMutateAsync.mockRejectedValue({
      response: { status: 422, data: { errors: { senha_atual: ['Senha atual incorreta'] } } },
    });
    const { result } = renderHook(() => useAlterarSenhaForm());
    preencherValido(result);
    await act(async () => {
      await result.current.submit();
    });

    expect(result.current.errors.senha_atual).toBe('Senha atual incorreta');
    expect(result.current.generalError).toBeNull();
  });

  it('401 vira erro geral de sessão, não erro de senha_atual', async () => {
    mockMutateAsync.mockRejectedValue({ response: { status: 401, data: { message: 'Unauthenticated' } } });
    const { result } = renderHook(() => useAlterarSenhaForm());
    preencherValido(result);
    await act(async () => {
      await result.current.submit();
    });

    expect(result.current.errors.senha_atual).toBeUndefined();
    expect(result.current.generalError).toMatch(/sessão expirou/i);
  });

  it('valida localmente antes de chamar a mutação', async () => {
    const { result } = renderHook(() => useAlterarSenhaForm());
    // senha curta + confirmação divergente
    act(() => {
      result.current.setField('senha_atual', 'atual123');
      result.current.setField('senha', 'curta');
      result.current.setField('senha_confirmation', 'outra');
    });
    await act(async () => {
      await result.current.submit();
    });

    expect(mockMutateAsync).not.toHaveBeenCalled();
    expect(result.current.errors.senha).toBeDefined();
    expect(result.current.errors.senha_confirmation).toBeDefined();
  });
});
