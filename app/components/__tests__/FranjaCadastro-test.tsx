import React from 'react';
import { act, fireEvent, render } from '@testing-library/react-native';

import { FranjaCadastro } from '@/components/FranjaCadastro';
import { setPrecoVisivel } from '@/lib/precoVisivel';

let mockStatus = 'guest';
jest.mock('@/providers/AuthProvider', () => ({ useAuth: () => ({ status: mockStatus }) }));
const mockPush = jest.fn();
jest.mock('expo-router', () => ({ router: { push: (...a: unknown[]) => mockPush(...a) } }));

afterEach(() => {
  act(() => setPrecoVisivel(true));
  mockStatus = 'guest';
  mockPush.mockReset();
});

it('trava desligada (preço visível): nada muda, sem franja', () => {
  expect(render(<FranjaCadastro />).queryByTestId('franja-cadastro')).toBeNull();
});

it('visitante sem preço: link acessível (texto inteiro, ≥ 44 px) que abre o cadastro', () => {
  setPrecoVisivel(false);
  const { getByTestId } = render(<FranjaCadastro />);
  const franja = getByTestId('franja-cadastro');
  expect(franja.props.accessibilityRole).toBe('link');
  expect(franja.props.accessibilityLabel).toBe('Quero me cadastrar para receber promoções');
  expect(franja.props.style.minHeight).toBeGreaterThanOrEqual(44);
  fireEvent.press(franja);
  expect(mockPush).toHaveBeenCalledWith('/cadastro');
});

it('logado (pendente) não vê a franja, e ela some quando o preço volta', () => {
  setPrecoVisivel(false);
  mockStatus = 'authenticated';
  expect(render(<FranjaCadastro />).queryByTestId('franja-cadastro')).toBeNull();

  mockStatus = 'guest';
  const visitante = render(<FranjaCadastro />);
  expect(visitante.queryByTestId('franja-cadastro')).toBeTruthy();
  act(() => setPrecoVisivel(true));
  expect(visitante.queryByTestId('franja-cadastro')).toBeNull();
});
