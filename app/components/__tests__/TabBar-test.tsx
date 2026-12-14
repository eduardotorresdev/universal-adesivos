import React from 'react';
import { render } from '@testing-library/react-native';
import { TabBar } from '@/components/ui/TabBar';

jest.mock('@/components/ui/Icon', () => ({ Icon: () => null }));

// #110: pedidos em andamento no item Pedidos.
describe('TabBar — badge de pedidos', () => {
  it('mostra a contagem e inclui no rótulo de acessibilidade', () => {
    const { getByTestId, getByText } = render(<TabBar active="home" ordersCount={2} />);
    expect(getByText('2')).toBeTruthy();
    expect(getByTestId('tab-orders').props.accessibilityLabel).toBe('Pedidos, 2 em andamento');
  });

  it('sem pedido em andamento não mostra badge e o rótulo é só "Pedidos"', () => {
    const { getByTestId, queryByText } = render(<TabBar active="home" ordersCount={0} />);
    expect(queryByText('0')).toBeNull();
    expect(getByTestId('tab-orders').props.accessibilityLabel).toBe('Pedidos');
  });
});
