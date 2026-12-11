import React from 'react';
import { render, fireEvent, act } from '@testing-library/react-native';
import { AddToCart } from '@/components/ui/Stepper';

describe('AddToCart', () => {
  it('mostra "Adicionar" quando value <= 0', () => {
    const { getByText, queryByText } = render(<AddToCart value={0} onChange={jest.fn()} />);
    expect(getByText('Adicionar')).toBeTruthy();
    // sem número de counter visível
    expect(queryByText('1')).toBeNull();
  });

  it('vai direto para o counter quando value > 0 no mount (add externo)', () => {
    const { getByText, queryByText } = render(<AddToCart value={2} onChange={jest.fn()} />);
    expect(getByText('2')).toBeTruthy();
    expect(queryByText('Adicionado')).toBeNull();
  });

  it('chama onChange(1) ao tocar em "Adicionar"', () => {
    const onChange = jest.fn();
    const { getByText } = render(<AddToCart value={0} onChange={onChange} />);
    fireEvent.press(getByText('Adicionar'));
    expect(onChange).toHaveBeenCalledWith(1);
  });

  describe('confirmação → counter', () => {
    beforeEach(() => jest.useFakeTimers());
    afterEach(() => jest.useRealTimers());

    it('após 1.25s + fade-out revela o counter', () => {
      const onChange = jest.fn();
      const { getByText, queryByText, rerender } = render(<AddToCart value={0} onChange={onChange} />);

      fireEvent.press(getByText('Adicionar'));
      // simula o value controlado subindo para 1 (como o catálogo faria)
      rerender(<AddToCart value={1} onChange={onChange} />);

      // 1.25s → inicia o fade-out de "Adicionado"; o counter já aparece por baixo
      act(() => {
        jest.advanceTimersByTime(1250);
      });
      expect(getByText('1')).toBeTruthy(); // miolo do counter visível durante o fade

      // ao fim do fade (~240ms) a camada "Adicionado" é desmontada
      act(() => {
        jest.advanceTimersByTime(300);
      });
      expect(queryByText('Adicionado')).toBeNull();
    });

    it('unmount durante a confirmação não lança nem deixa timer pendente', () => {
      const { getByText, unmount } = render(<AddToCart value={0} onChange={jest.fn()} />);
      fireEvent.press(getByText('Adicionar'));
      expect(() => {
        unmount();
        jest.advanceTimersByTime(1250);
      }).not.toThrow();
    });
  });
});
