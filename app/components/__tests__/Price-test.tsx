import React from 'react';
import { render } from '@testing-library/react-native';
import { Price, AnimatedPrice } from '@/components/ui/Price';

describe('Price', () => {
  it('mostra o preço atual formatado em BRL', () => {
    const { getByText } = render(<Price value={24.9} />);
    expect(getByText('R$ 24,90')).toBeTruthy();
  });

  it('mostra o preço anterior riscado e o desconto quando há prev', () => {
    const { getByText } = render(<Price value={24.9} prev={29.0} />);
    expect(getByText('R$ 29,00')).toBeTruthy(); // prev
    expect(getByText('R$ 24,90')).toBeTruthy(); // now
    expect(getByText('-14%')).toBeTruthy(); // round((1 - 24.9/29) * 100)
  });

  it('não mostra desconto quando prev <= value', () => {
    const { queryByText } = render(<Price value={29} prev={29} />);
    expect(queryByText(/%/)).toBeNull();
  });

  it('reserva a linha do riscado (placeholder invisível) quando reserveStrike e sem prev', () => {
    const { getByText, queryByText } = render(
      <Price value={2.9} variant="vertical" reserveStrike />,
    );
    expect(getByText('R$ 2,90')).toBeTruthy(); // valor visível
    expect(queryByText(/%/)).toBeNull(); // sem badge de desconto

    // o placeholder ocupa a linha do riscado, porém com opacity 0 (não visível)
    const placeholder = getByText('R$ 0,00');
    const flat = Object.assign({}, ...[].concat(placeholder.props.style));
    expect(flat.opacity).toBe(0);
  });

  it('não reserva linha quando reserveStrike e sem prev na variante horizontal', () => {
    const { queryByText } = render(<Price value={2.9} reserveStrike />);
    expect(queryByText('R$ 0,00')).toBeNull(); // placeholder só na variante vertical
  });
});

describe('AnimatedPrice', () => {
  // a camada animada + o sizer invisível renderizam o preço, então casa mais de 1×
  it('mostra o preço inicial', () => {
    const { getAllByText } = render(<AnimatedPrice value={24.9} pkgIndex={0} />);
    expect(getAllByText('R$ 24,90').length).toBeGreaterThan(0);
  });

  it('monta o novo preço ao trocar value + pkgIndex', () => {
    const { getAllByText, rerender } = render(<AnimatedPrice value={24.9} pkgIndex={0} />);
    rerender(<AnimatedPrice value={39.9} pkgIndex={1} />);
    expect(getAllByText('R$ 39,90').length).toBeGreaterThan(0);
  });
});
