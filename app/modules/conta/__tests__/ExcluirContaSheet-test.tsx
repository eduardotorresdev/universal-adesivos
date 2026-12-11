import React from 'react';
import { fireEvent, render } from '@testing-library/react-native';

import { ExcluirContaSheet } from '@/modules/conta/components/ExcluirContaSheet';

jest.mock('react-native-safe-area-context', () => ({
  useSafeAreaInsets: () => ({ top: 0, right: 0, bottom: 0, left: 0 }),
}));

const mockSubmit = jest.fn();
let mockPodeExcluir = false;
jest.mock('@/modules/conta/logic/useExcluirContaForm', () => ({
  useExcluirContaForm: () => ({
    confirmacao: mockPodeExcluir ? 'EXCLUIR' : '',
    setConfirmacao: jest.fn(),
    podeExcluir: mockPodeExcluir,
    submit: mockSubmit,
    reset: jest.fn(),
    error: null,
    isSubmitting: false,
  }),
}));

beforeEach(() => {
  mockSubmit.mockReset();
  mockPodeExcluir = false;
});

// Com o teclado aberto o botão pode ficar escondido: o "concluir" do teclado também confirma.
describe('ExcluirContaSheet', () => {
  it('confirma pelo return do teclado quando EXCLUIR foi digitado', () => {
    mockPodeExcluir = true;
    const { getByTestId } = render(<ExcluirContaSheet visible onClose={jest.fn()} />);

    fireEvent(getByTestId('excluir-conta-confirmacao'), 'submitEditing');

    expect(mockSubmit).toHaveBeenCalledTimes(1);
  });

  it('o return do teclado não confirma sem a palavra', () => {
    const { getByTestId } = render(<ExcluirContaSheet visible onClose={jest.fn()} />);

    fireEvent(getByTestId('excluir-conta-confirmacao'), 'submitEditing');

    expect(mockSubmit).not.toHaveBeenCalled();
  });
});
