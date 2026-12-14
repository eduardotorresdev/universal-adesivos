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

  // #105: a galeria repetia a foto principal 6 vezes.
  it('mostra uma thumb por foto real do produto e o contador com o total', () => {
    const fotos = [{ uri: 'https://example.com/a.jpg' }, { uri: 'https://example.com/b.jpg' }];
    const { getByTestId, queryByTestId, getByText } = renderLB({
      product: { ...product, img: fotos[0], images: fotos },
    });
    expect(getByTestId('thumb-0')).toBeTruthy();
    expect(getByTestId('thumb-1')).toBeTruthy();
    expect(queryByTestId('thumb-2')).toBeNull();
    expect(getByText('1 / 2')).toBeTruthy();
  });

  it('com uma foto só, esconde a faixa de thumbs e o contador', () => {
    const { queryByTestId, queryByText } = renderLB({
      product: { ...product, images: [{ uri: 'https://example.com/a.jpg' }] },
    });
    expect(queryByTestId('thumb-carousel')).toBeNull();
    expect(queryByText(/\d+ \/ \d+/)).toBeNull();
  });
});

