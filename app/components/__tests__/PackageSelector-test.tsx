/** TestFlight build 7: os 2 chips do card saíam "Embala..." / "Embala..." e o dropdown do carrinho "Embalagem com 10...". */
import React from 'react';
import { PixelRatio } from 'react-native';
import { render, fireEvent } from '@testing-library/react-native';
import { PackageSelector, rotulosCurtos } from '@/components/ui/PackageSelector';
import type { Pkg } from '@/mocks/products';

const dois: Pkg[] = [
  { id: 1, label: 'Embalagem com 1 unidade', price: 5 },
  { id: 2, label: 'Embalagem com 10 unidades', price: 40 },
];
const layout = (width: number) => ({ nativeEvent: { layout: { width, height: 32, x: 0, y: 0 } } });

beforeEach(() => jest.spyOn(PixelRatio, 'getFontScale').mockReturnValue(1));
afterEach(() => jest.restoreAllMocks());

describe('rotulosCurtos', () => {
  it('tira o prefixo comum e depois abrevia "unidade(s)"', () => {
    expect(rotulosCurtos(['Embalagem com 1 unidade', 'Embalagem com 10 unidades'])).toEqual([
      ['Embalagem com 1 unidade', 'Embalagem com 10 unidades'],
      ['1 unidade', '10 unidades'],
      ['1 un', '10 un'],
    ]);
  });

  it('sem prefixo comum nem "unidade", fica só o completo; nunca deixa opções iguais', () => {
    expect(rotulosCurtos(['Cartela', 'Kit 10'])).toEqual([['Cartela', 'Kit 10']]);
    // "un" deixaria as duas iguais: esse nível é descartado.
    expect(rotulosCurtos(['Caixa com 1 unidade', 'Caixa com 1 unidades'])).toEqual([
      ['Caixa com 1 unidade', 'Caixa com 1 unidades'],
      ['Unidade', 'Unidades'],
    ]);
  });
});

describe('PackageSelector com rótulos longos do CMS', () => {
  it('card do catálogo em 2 colunas (~140 pt): chips "1 un" e "10 un", rótulo completo no leitor de tela', () => {
    const onSelect = jest.fn();
    const { getByTestId, getByText, getByLabelText } = render(
      <PackageSelector pkgs={dois} selected={0} onSelect={onSelect} onOpenDrawer={() => {}} />,
    );
    fireEvent(getByTestId('package-selector'), 'layout', layout(140));

    expect(getByText('1 un')).toBeTruthy();
    expect(getByText('10 un')).toBeTruthy();
    fireEvent.press(getByLabelText('Embalagem com 10 unidades'));
    expect(onSelect).toHaveBeenCalledWith(1);
  });

  it('com espaço, usa o mais completo que cabe', () => {
    const { getByTestId, getByText } = render(<PackageSelector pkgs={dois} selected={0} onSelect={() => {}} />);
    fireEvent(getByTestId('package-selector'), 'layout', layout(220));
    expect(getByText('10 unidades')).toBeTruthy();
    fireEvent(getByTestId('package-selector'), 'layout', layout(400));
    expect(getByText('Embalagem com 10 unidades')).toBeTruthy();
  });

  it('carrinho, 3+ embalagens: o dropdown mostra sem o prefixo comum e o leitor de tela lê o completo', () => {
    const tres: Pkg[] = [...dois, { id: 3, label: 'Embalagem com 50 unidades', price: 150 }];
    const { getByText, getByLabelText } = render(
      <PackageSelector pkgs={tres} selected={1} onSelect={() => {}} onOpenDrawer={() => {}} />,
    );
    expect(getByText('10 unidades')).toBeTruthy();
    expect(getByLabelText('Embalagem com 10 unidades')).toBeTruthy();
  });
});
