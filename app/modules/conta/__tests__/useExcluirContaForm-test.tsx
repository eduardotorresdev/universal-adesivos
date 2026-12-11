import { act, renderHook } from '@testing-library/react-native';

import { useExcluirContaForm } from '@/modules/conta';

const mockExcluirConta = jest.fn();
jest.mock('@/providers/AuthProvider', () => ({
  useAuth: () => ({ excluirConta: mockExcluirConta }),
}));

const mockReplace = jest.fn();
jest.mock('expo-router', () => ({
  router: { replace: (...args: unknown[]) => mockReplace(...args) },
}));

beforeEach(() => {
  mockExcluirConta.mockReset();
  mockReplace.mockReset();
});

async function submeter(result: { current: ReturnType<typeof useExcluirContaForm> }) {
  await act(async () => {
    await result.current.submit();
  });
}

describe('useExcluirContaForm', () => {
  it('só libera a exclusão com EXCLUIR digitado', () => {
    const { result } = renderHook(() => useExcluirContaForm());
    expect(result.current.podeExcluir).toBe(false);

    act(() => result.current.setConfirmacao('excluir '));
    expect(result.current.podeExcluir).toBe(true);
  });

  it('sem a confirmação, não chama a exclusão', async () => {
    const { result } = renderHook(() => useExcluirContaForm());
    act(() => result.current.setConfirmacao('sim'));
    await submeter(result);

    expect(mockExcluirConta).not.toHaveBeenCalled();
    expect(mockReplace).not.toHaveBeenCalled();
  });

  it('com sucesso: exclui e leva ao login com o aviso de conta excluída', async () => {
    mockExcluirConta.mockResolvedValue(undefined);
    const { result } = renderHook(() => useExcluirContaForm());
    act(() => result.current.setConfirmacao('EXCLUIR'));
    await submeter(result);

    expect(mockExcluirConta).toHaveBeenCalledTimes(1);
    expect(mockReplace).toHaveBeenCalledWith('/login?variant=excluida');
    expect(result.current.error).toBeNull();
  });

  it('na falha: mostra erro genérico, não navega e permite tentar de novo', async () => {
    mockExcluirConta.mockRejectedValue(new Error('Request failed with status code 500'));
    const { result } = renderHook(() => useExcluirContaForm());
    act(() => result.current.setConfirmacao('EXCLUIR'));
    await submeter(result);

    expect(result.current.error).toBe('Não foi possível excluir sua conta. Tente novamente.');
    expect(result.current.isSubmitting).toBe(false);
    expect(mockReplace).not.toHaveBeenCalled();

    // Editar a confirmação limpa o erro.
    act(() => result.current.setConfirmacao('EXCLUIR '));
    expect(result.current.error).toBeNull();
  });

  it('reset limpa a confirmação e o erro', async () => {
    mockExcluirConta.mockRejectedValue(new Error('falhou'));
    const { result } = renderHook(() => useExcluirContaForm());
    act(() => result.current.setConfirmacao('EXCLUIR'));
    await submeter(result);

    act(() => result.current.reset());
    expect(result.current.confirmacao).toBe('');
    expect(result.current.error).toBeNull();
    expect(result.current.podeExcluir).toBe(false);
  });
});
