/** Tela de sucesso: o aviso de brinde só vem de um sinal; texto da rota nunca aparece. */
import React from 'react';
import { render } from '@testing-library/react-native';

let mockParams: Record<string, string> = {};
jest.mock('expo-router', () => ({
  router: { replace: jest.fn(), push: jest.fn() },
  useLocalSearchParams: () => mockParams,
  // Foco imediato: roda o efeito e guarda o cleanup (= sair da tela).
  useFocusEffect: (cb: () => void | (() => void)) => {
    const React = require('react');
    React.useEffect(cb, [cb]);
  },
}));
const mockSetStatusBarStyle = jest.fn();
jest.mock('expo-status-bar', () => ({ setStatusBarStyle: (s: string) => mockSetStatusBarStyle(s) }));
jest.mock('@/providers/AuthProvider', () => ({ useAuth: () => ({ isAuthenticated: false }) }));
jest.mock('@/modules/notifications', () => ({ ativarNotificacoes: jest.fn() }));
jest.mock('@/components/ui/Icon', () => ({ Icon: () => null }));

import SucessoScreen from '@/app/sucesso';
import { AVISO_BRINDE_ESGOTADO } from '@/modules/checkout';

const PHISHING = 'Ligue para 0800-GOLPE e informe seu cartão';

it('texto arbitrário em param de rota não aparece na tela', () => {
  mockParams = { id: '1', economia: '0', avisoBrinde: PHISHING, brindeEsgotado: PHISHING };
  const { queryByText } = render(<SucessoScreen />);
  expect(queryByText(PHISHING)).toBeNull();
  expect(queryByText(AVISO_BRINDE_ESGOTADO)).toBeNull();
});

it('com brindeEsgotado=1 mostra o aviso de texto fixo', () => {
  mockParams = { id: '1', economia: '0', brindeEsgotado: '1' };
  const { getByText } = render(<SucessoScreen />);
  expect(getByText(AVISO_BRINDE_ESGOTADO)).toBeTruthy();
});

// #108: header quase preto com a status bar escura (texto preto) no iOS.
it('deixa a status bar clara em foco e volta para a escura ao sair', () => {
  mockParams = { id: '1', economia: '0' };
  mockSetStatusBarStyle.mockClear();
  const { unmount } = render(<SucessoScreen />);
  expect(mockSetStatusBarStyle).toHaveBeenLastCalledWith('light');
  unmount();
  expect(mockSetStatusBarStyle).toHaveBeenLastCalledWith('dark');
});
