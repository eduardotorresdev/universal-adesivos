import React from 'react';
import { PixelRatio } from 'react-native';
import { render, fireEvent } from '@testing-library/react-native';
import { CartRow, CrossSellItem, GiftRow } from '@/components/ui/CartItems';
import { chipsCabem } from '@/components/ui/PackageSelector';
import type { Product } from '@/mocks/products';

const base: Product = {
  id: 1,
  title: 'Adesivo Teste',
  tag: '',
  pkgs: [
    { id: 10, label: 'cartela com 40 unidades sortidas', price: 89.9 },
    { id: 11, label: 'embalagem econômica com 100 unidades', price: 199.9 },
  ],
};

const renderRow = (product: Product) =>
  render(
    <CartRow product={product} qty={1} pkgIndex={0} onQty={() => {}} onSelectPkg={() => {}} onOpenDrawer={() => {}} />,
  );

// Fonte padrão do aparelho; o mock do jest não devolve 1.
beforeEach(() => jest.spyOn(PixelRatio, 'getFontScale').mockReturnValue(1));
afterEach(() => jest.restoreAllMocks());

const layout = (width: number) => ({ nativeEvent: { layout: { width, height: 32, x: 0, y: 0 } } });

// #107: o tipo de embalagem empurrava o preço para fora da tela.
describe('CartRow — embalagem e preço (#107)', () => {
  it('o preço não encolhe e a embalagem encolhe no espaço que sobra', () => {
    const { getByTestId, getByText } = renderRow(base);
    expect(getByTestId('cart-preco-1').props.style).toMatchObject({ flexShrink: 0, marginLeft: 8 });
    expect(getByTestId('cart-embalagem-1').props.style).toMatchObject({ flexShrink: 1, minWidth: 0 });
    expect(getByText('R$ 89,90')).toBeTruthy();
  });

  it('com nomes longos numa tela estreita, os chips viram o dropdown com a embalagem escolhida', () => {
    const { getByTestId, queryByText, getByText, getByLabelText } = renderRow(base);
    fireEvent(getByTestId('package-selector'), 'layout', layout(130)); // iPhone SE: ~130 pt para a embalagem

    // Rótulo encurtado no dropdown; o completo fica no leitor de tela e no drawer.
    expect(getByText('Cartela com 40 un sortidas')).toBeTruthy();
    expect(getByLabelText('Cartela com 40 unidades sortidas')).toBeTruthy();
    expect(queryByText(/Embalagem econômica/)).toBeNull();
  });

  it('com nomes curtos que cabem, mantém os 2 chips', () => {
    const curto = { ...base, pkgs: [{ id: 10, label: 'unidade', price: 3 }, { id: 11, label: 'kit 10', price: 25 }] };
    const { getByTestId, getByText } = renderRow(curto);
    fireEvent(getByTestId('package-selector'), 'layout', layout(170));

    expect(getByText('Unidade')).toBeTruthy();
    expect(getByText('Kit 10')).toBeTruthy();
  });

  it('chipsCabem estima o texto mais o padding de cada chip', () => {
    expect(chipsCabem(['Unidade', 'Kit 10'], 170)).toBe(true);
    expect(chipsCabem(['Unidade', 'Kit 10'], 120)).toBe(false);
    expect(chipsCabem(['Cartela com 40 unidades', 'Kit 10'], 130)).toBe(false);
  });

  it('chipsCabem considera a fonte de acessibilidade ampliada', () => {
    jest.spyOn(PixelRatio, 'getFontScale').mockReturnValue(1.5);
    expect(chipsCabem(['Unidade', 'Kit 10'], 170)).toBe(false);
  });
});

describe('CrossSellItem (#114)', () => {
  it('item sem embalagem não renderiza nem quebra', () => {
    const { toJSON } = render(<CrossSellItem product={{ ...base, pkgs: [] }} testID="cs" />);
    expect(toJSON()).toBeNull();
  });
});

describe('GiftRow (#119 B9)', () => {
  it('mostra o badge de quantidade só quando recebe um número', () => {
    const { queryByText, rerender } = render(<GiftRow product={base} qtyBadge={3} />);
    expect(queryByText('3')).toBeTruthy();
    rerender(<GiftRow product={base} />);
    expect(queryByText('1')).toBeNull();
  });
});
