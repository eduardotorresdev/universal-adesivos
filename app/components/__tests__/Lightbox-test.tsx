import React from 'react';
import { Image } from 'react-native';
import { render, fireEvent } from '@testing-library/react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
const mockSetStatusBarStyle = jest.fn();
jest.mock('expo-status-bar', () => ({
  setStatusBarStyle: (st: string) => mockSetStatusBarStyle(st),
  StatusBar: () => null,
}));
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

  // #105 (revisão do UX): no fim do swipe o vizinho já montado vira o central, sem remontar.
  it('trocar de foto reaproveita o slide já montado (key estável por foto)', () => {
    const fotos = ['a', 'b', 'c'].map((n) => ({ uri: `https://example.com/${n}.jpg` }));
    const { getByTestId, queryByTestId } = renderLB({ product: { ...product, img: fotos[0], images: fotos } });
    expect(queryByTestId('lightbox-slide-2')).toBeNull(); // janela [0, 1]
    const vizinho = getByTestId('lightbox-slide-1');

    fireEvent.press(getByTestId('thumb-1'));

    expect(getByTestId('lightbox-slide-1')).toBe(vizinho);
    expect(getByTestId('lightbox-slide-0')).toBeTruthy();
    expect(getByTestId('lightbox-slide-2')).toBeTruthy();
  });

  it('pré-carrega as outras fotos ao abrir', () => {
    const prefetch = jest.spyOn(Image, 'prefetch').mockResolvedValue(true);
    jest.spyOn(global, 'requestAnimationFrame').mockImplementation(() => 0);
    const fotos = ['a', 'b', 'c'].map((n) => ({ uri: `https://example.com/${n}.jpg` }));
    renderLB({ product: { ...product, img: fotos[0], images: fotos } });
    expect(prefetch.mock.calls.map((c) => c[0])).toEqual(['https://example.com/b.jpg', 'https://example.com/c.jpg']);
    jest.restoreAllMocks();
  });

  // #108: fundo escuro com a status bar escura do catálogo.
  it('deixa a status bar clara enquanto montada e volta para a escura ao desmontar', () => {
    mockSetStatusBarStyle.mockClear();
    const { unmount } = renderLB();
    expect(mockSetStatusBarStyle).toHaveBeenLastCalledWith('light');
    unmount();
    expect(mockSetStatusBarStyle).toHaveBeenLastCalledWith('dark');
  });
});
