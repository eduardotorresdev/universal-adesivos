import React from 'react';
import { act, render, fireEvent } from '@testing-library/react-native';
import { ProductCard } from '@/components/ui/ProductCard';
import { productById } from '@/mocks/products';
import { setPrecoVisivel } from '@/lib/precoVisivel';

const product = productById(764)!; // Adesivo Aranha G Preta, promo

describe('ProductCard', () => {
  it('renderiza título do produto', () => {
    const { getByText } = render(<ProductCard product={product} />);
    expect(getByText(product.title)).toBeTruthy();
  });

  it('mostra "Adicionar" quando não há quantidade no carrinho', () => {
    const { getByText } = render(<ProductCard product={product} qty={0} />);
    expect(getByText('Adicionar')).toBeTruthy();
  });

  it('chama onQtyChange(1) ao tocar em Adicionar', () => {
    const onQtyChange = jest.fn();
    const { getByText } = render(<ProductCard product={product} qty={0} onQtyChange={onQtyChange} />);
    fireEvent.press(getByText('Adicionar'));
    expect(onQtyChange).toHaveBeenCalledWith(1);
  });

  it('tocar na imagem aciona onPress (Lightbox) com o rect de origem', () => {
    const onPress = jest.fn();
    // O card mede a imagem (measureInWindow) para a transição hero da Lightbox.
    // O mock nativo do RN deixa measureInWindow no-op, então a sobrescrevemos nas
    // instâncias para invocar o callback de medição de forma síncrona.
    const view = render(<ProductCard product={product} onPress={onPress} />);
    type NodeWithMeasure = { instance: { measureInWindow?: unknown } | null };
    const findAll = view.UNSAFE_root.findAll.bind(view.UNSAFE_root) as (
      pred: (n: NodeWithMeasure) => boolean,
    ) => NodeWithMeasure[];
    findAll((n) => typeof n.instance?.measureInWindow === 'function').forEach((n) => {
      n.instance!.measureInWindow = (cb: (x: number, y: number, w: number, h: number) => void) =>
        cb(10, 20, 160, 160);
    });
    fireEvent.press(view.getByTestId('product-card-image'));
    expect(onPress).toHaveBeenCalledWith({ x: 10, y: 20, width: 160, height: 160 });
  });

  it('tocar no título aciona onOpenDetails (tela interna), não a Lightbox', () => {
    const onPress = jest.fn();
    const onOpenDetails = jest.fn();
    const { getByText } = render(
      <ProductCard product={product} onPress={onPress} onOpenDetails={onOpenDetails} />,
    );

    fireEvent.press(getByText(product.title));
    expect(onOpenDetails).toHaveBeenCalledTimes(1);
    expect(onPress).not.toHaveBeenCalled();

    fireEvent.press(getByText(product.title));
    expect(onOpenDetails).toHaveBeenCalledTimes(2);
  });

  it('produto exclusivo mostra a tag "Exclusivo" (precede promo, que o 764 também tem)', () => {
    const { getByText, queryByText } = render(<ProductCard product={{ ...product, exclusivo: true }} />);
    expect(getByText('Exclusivo')).toBeTruthy();
    expect(queryByText('Promoção')).toBeNull();
  });

  it('produto aberto (sem exclusivo) mantém a tag de promoção intacta', () => {
    const { getByText, queryByText } = render(<ProductCard product={product} />);
    expect(getByText('Promoção')).toBeTruthy();
    expect(queryByText('Exclusivo')).toBeNull();
  });
});

describe('cadastro com aprovação (preço oculto pela API)', () => {
  afterEach(() => act(() => setPrecoVisivel(true)));

  it('sem preço e sem "Adicionar": o card fica só vitrine', () => {
    setPrecoVisivel(false);
    const { queryByText, queryByTestId, getByText } = render(<ProductCard product={product} qty={0} />);
    expect(getByText(product.title)).toBeTruthy();
    expect(queryByText('Adicionar')).toBeNull();
    expect(queryByText(/R\$/)).toBeNull();
    expect(queryByTestId('product-card-acao')).toBeNull();
  });
});
