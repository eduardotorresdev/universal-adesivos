/**
 * Tela "Esqueci a senha": e-mail do login pré-preenchido → POST de recuperação →
 * mensagem genérica da API (#160). Service e navegação mockados.
 */
import React from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, waitFor } from '@testing-library/react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

jest.mock('expo-router', () => ({
  __esModule: true,
  useLocalSearchParams: jest.fn(() => ({ email: 'maria@example.test' })),
  useFocusEffect: jest.fn(),
  router: { push: jest.fn(), back: jest.fn(), replace: jest.fn(), canGoBack: jest.fn(() => false) },
}));

const mockRecuperarSenha = jest.fn();
jest.mock('@/services/auth', () => ({
  ...jest.requireActual('@/services/auth'),
  recuperarSenha: (input: unknown) => mockRecuperarSenha(input),
}));

import { router, useLocalSearchParams } from 'expo-router';
import EsqueciSenhaScreen from '@/app/esqueci-senha';

const safeAreaMetrics = { frame: { x: 0, y: 0, width: 390, height: 844 }, insets: { top: 0, left: 0, right: 0, bottom: 0 } };

function renderScreen() {
  const client = new QueryClient({ defaultOptions: { mutations: { retry: false } } });
  return render(
    <SafeAreaProvider initialMetrics={safeAreaMetrics}>
      <QueryClientProvider client={client}>
        <EsqueciSenhaScreen />
      </QueryClientProvider>
    </SafeAreaProvider>,
  );
}

beforeEach(() => {
  mockRecuperarSenha.mockReset();
  (useLocalSearchParams as jest.Mock).mockReturnValue({ email: 'maria@example.test' });
  (router.replace as jest.Mock).mockClear();
});

describe('EsqueciSenhaScreen', () => {
  it('vem com o e-mail do login e mostra a mensagem da API depois de enviar', async () => {
    mockRecuperarSenha.mockResolvedValue({ message: 'Se houver uma conta com este e-mail, enviamos um link para redefinir a senha.' });
    const screen = renderScreen();

    expect(screen.getByTestId('esqueci-email').props.value).toBe('maria@example.test');
    fireEvent.press(screen.getByTestId('esqueci-enviar'));

    await waitFor(() => expect(screen.getByTestId('esqueci-sucesso')).toBeTruthy());
    expect(mockRecuperarSenha).toHaveBeenCalledWith({ email: 'maria@example.test' });
    // O e-mail digitado aparece na confirmação; o texto segue genérico (não diz se a conta existe).
    expect(screen.getByTestId('esqueci-sucesso')).toHaveTextContent(
      'Se houver uma conta com maria@example.test, enviamos um link para redefinir a senha.',
    );

    fireEvent.press(screen.getByTestId('esqueci-voltar'));
    expect(router.replace).toHaveBeenCalledWith('/login');
  });

  it('sem e-mail não envia', () => {
    (useLocalSearchParams as jest.Mock).mockReturnValue({});
    const screen = renderScreen();

    fireEvent.press(screen.getByTestId('esqueci-enviar'));

    expect(mockRecuperarSenha).not.toHaveBeenCalled();
  });

  it('erro da API (ex.: 429) aparece na tela', async () => {
    mockRecuperarSenha.mockRejectedValue({ response: { status: 429, data: { message: 'Muitas tentativas. Aguarde um minuto e tente novamente.' } } });
    const screen = renderScreen();

    fireEvent.changeText(screen.getByTestId('esqueci-email'), 'outro@example.test');
    fireEvent.press(screen.getByTestId('esqueci-enviar'));

    await waitFor(() => expect(screen.getByTestId('esqueci-erro')).toBeTruthy());
    expect(mockRecuperarSenha).toHaveBeenCalledWith({ email: 'outro@example.test' });
    expect(screen.getByText('Muitas tentativas. Aguarde um minuto e tente novamente.')).toBeTruthy();
  });
});
