/** #156: preço por unidade em destaque, total do pacote embaixo e selo de economia. */
import React from 'react';
import { render } from '@testing-library/react-native';
import { ProductCard } from '@/components/ui/ProductCard';
import { PkgRadioList } from '@/components/ui/PkgRadioList';
import { CartRow } from '@/components/ui/CartItems';
import type { Product } from '@/mocks/products';

const capa: Product = {
  id: 9,
  title: 'Capa Teste',
  tag: '',
  pkgs: [
    { id: 1, label: 'unidade', price: 16, quantidade: 1 },
    { id: 2, label: 'pacote com 50 unidades', price: 700, quantidade: 50 },
  ],
};

describe('preço por unidade (#156)', () => {
  it('card: pacote mostra "R$ 14,00 cada", "R$ 700,00 o pacote" e o selo; a unidade não muda', () => {
    const pacote = render(<ProductCard product={capa} pkgIndex={1} />);
    expect(pacote.getAllByText(/R\$ 14,00/).length).toBeGreaterThan(0);
    expect(pacote.getAllByText('R$ 700,00 o pacote').length).toBeGreaterThan(0);
    expect(pacote.getAllByText('-12% por unidade').length).toBeGreaterThan(0);

    const unidade = render(<ProductCard product={capa} pkgIndex={0} />);
    expect(unidade.queryByText(/o pacote/)).toBeNull();
    expect(unidade.queryByText(/por unidade/)).toBeNull();
  });

  it('pacote mais caro por unidade: mostra o unitário, sem selo', () => {
    const caro = { ...capa, pkgs: [capa.pkgs[0], { ...capa.pkgs[1], price: 900 }] };
    const { getAllByText, queryByText } = render(<ProductCard product={caro} pkgIndex={1} />);
    expect(getAllByText('R$ 900,00 o pacote').length).toBeGreaterThan(0);
    expect(queryByText(/por unidade/)).toBeNull();
  });

  it('lista de embalagens (produto e drawer): unitário e selo na opção do pacote', () => {
    const { getByText, getByTestId } = render(<PkgRadioList pkgs={capa.pkgs} selected={1} onSelect={() => {}} />);
    expect(getByText('R$ 14,00 cada')).toBeTruthy();
    expect(getByText('-12% por unidade')).toBeTruthy();
    expect(getByTestId('pkg-1')).toBeTruthy();
  });

  it('carrinho: o total da linha continua pacote × quantidade, com o unitário embaixo', () => {
    const { getByText, getByTestId } = render(
      <CartRow product={capa} qty={2} pkgIndex={1} onQty={() => {}} onSelectPkg={() => {}} onOpenDrawer={() => {}} />,
    );
    expect(getByText('R$ 1.400,00')).toBeTruthy();
    expect(getByTestId('cart-unitario-9')).toBeTruthy();
    expect(getByText('R$ 14,00/un')).toBeTruthy();
  });
});
