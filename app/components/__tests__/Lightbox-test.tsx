import React from 'react';
import { render, fireEvent } from '@testing-library/react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { Lightbox } from '@/components/overlays/Lightbox';
import { productById } from '@/mocks/products';

const product = productById(764)!; // Adesivo Aranha G Preta

const noop = () => {};

const metrics = {
  frame: { x: 0, y: 0, width: 390, height: 844 },
  insets: { top: 47, left: 0, right: 0, bottom: 34 },
};

const renderLB = (props: Partial<React.ComponentProps<typeof Lightbox>> = {}) =>
  render(
    <SafeAreaProvider initialMetrics={metrics}>
      <Lightbox visible product={product} onClose={noop} onAdd={noop} onDetails={noop} {...props} />
    </SafeAreaProvider>,
  );

describe('Lightbox', () => {
  it('renderiza título quando visível', () => {
    const { getByText } = renderLB();
    expect(getByText(product.title)).toBeTruthy();
  });

  it('não renderiza nada sem product', () => {
    const { queryByText } = renderLB({ product: undefined });
    expect(queryByText('Adicionar')).toBeNull();
  });

  it('aciona onAdd ao tocar em Adicionar', () => {
    const onAdd = jest.fn();
    const { getByText } = renderLB({ onAdd });
    fireEvent.press(getByText('Adicionar'));
    expect(onAdd).toHaveBeenCalled();
  });

  it('aciona onDetails ao tocar em Ver detalhes', () => {
    const onDetails = jest.fn();
    const { getByText } = renderLB({ onDetails });
    fireEvent.press(getByText('Ver detalhes'));
    expect(onDetails).toHaveBeenCalled();
  });

  it('exibe a dica de pinça para ampliar', () => {
    const { getByText } = renderLB();
    expect(getByText('Pinça para ampliar')).toBeTruthy();
  });

  it('monta com topInset e origin sem quebrar a geometria do morph', () => {
    // Garante que o cálculo determinístico do rect (geo) não gera NaN/throw
    // quando o header tem altura e há um card de origem.
    const { getByText } = renderLB({
      topInset: 200,
      origin: { x: 16, y: 300, width: 170, height: 170 },
    });
    expect(getByText('Adicionar')).toBeTruthy();
  });
});
