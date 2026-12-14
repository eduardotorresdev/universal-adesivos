/** #156: preço por unidade em destaque, total do pacote embaixo e selo de economia. */
import React from 'react';
import { render } from '@testing-library/react-native';
import { PixelRatio } from 'react-native';
import { ProductCard } from '@/components/ui/ProductCard';
import { PkgRadioList } from '@/components/ui/PkgRadioList';
import { CartRow, CrossSellItem } from '@/components/ui/CartItems';
import { FavRow } from '@/components/ui/FavRow';
import type { Product } from '@/mocks/products';
import { rotuloAdicionar } from '@/lib/precoUnitario';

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

  it('favoritos e cross-sell mostram a embalagem mais econômica, a mesma que o Adicionar usa', () => {
    const fav = render(<FavRow product={capa} />);
    expect(fav.getAllByText('R$ 700,00')).toHaveLength(2); // preço e o total no botão
    expect(fav.getByText('R$ 14,00 cada · -12% por unidade')).toBeTruthy();

    const cross = render(<CrossSellItem product={capa} />);
    expect(cross.getByText('R$ 700,00')).toBeTruthy();
    expect(cross.getByText('R$ 14,00/un')).toBeTruthy();
  });

  it('embalagem com pares: "cada par" e "por par"; par não se compara com unidade', () => {
    const pares: Product = {
      ...capa,
      pkgs: [
        { id: 1, label: 'embalagem com 1 par', price: 7, quantidade: 1, unidade: 'par' },
        { id: 2, label: 'embalagem com 10 pares', price: 50, quantidade: 10, unidade: 'par' },
      ],
    };
    const { getAllByText } = render(<ProductCard product={pares} pkgIndex={1} />);
    expect(getAllByText(/cada par/).length).toBeGreaterThan(0);
    expect(getAllByText('-28% por par').length).toBeGreaterThan(0);

    const misturado: Product = {
      ...capa,
      pkgs: [
        { id: 1, label: 'embalagem com 1 par', price: 20, quantidade: 1, unidade: 'par' },
        { id: 2, label: 'embalagem com 10 unidades', price: 100, quantidade: 10, unidade: 'un' },
      ],
    };
    const m = render(<ProductCard product={misturado} pkgIndex={1} />);
    expect(m.queryByText(/por unidade|por par/)).toBeNull();
  });

  it('o Adicionar fica preso ao rodapé do card (grid alinhado com ou sem pacote)', () => {
    const { getByTestId } = render(<ProductCard product={capa} pkgIndex={1} />);
    expect(getByTestId('product-card-acao').props.style).toMatchObject({ marginTop: 'auto' });
  });

  it('card com pacote: "Adicionar" e o total do pacote numa 2ª linha; com unidade, só "Adicionar"', () => {
    const { getByTestId, getByLabelText, rerender, queryByTestId } = render(<ProductCard product={capa} pkgIndex={1} />);
    expect(getByTestId('add-to-cart-total')).toHaveTextContent('R$ 700,00');
    expect(getByLabelText('Adicionar, R$ 700,00')).toBeTruthy();

    rerender(<ProductCard product={capa} pkgIndex={0} />);
    expect(queryByTestId('add-to-cart-total')).toBeNull();
  });

  it('rotuloAdicionar: total = preço do pacote × quantidade, sem quebra no valor', () => {
    expect(rotuloAdicionar({ price: 229, quantidade: 10 })).toBe('Adicionar\u00a0· R$\u00a0229,00');
    expect(rotuloAdicionar({ price: 229, quantidade: 10 }, 3)).toBe('Adicionar\u00a0· R$\u00a0687,00');
    expect(rotuloAdicionar({ price: 29.9, quantidade: 1 }, 3)).toBe('Adicionar');
    expect(rotuloAdicionar(undefined)).toBe('Adicionar');
  });

  it('rotuloAdicionar sem largura para uma linha: "Adicionar" em cima e o valor embaixo, sem o "·"', () => {
    jest.spyOn(PixelRatio, 'getFontScale').mockReturnValue(1);
    expect(rotuloAdicionar({ price: 229, quantidade: 10 }, 1, 'Adicionar', 300)).toBe('Adicionar\u00a0· R$\u00a0229,00');
    expect(rotuloAdicionar({ price: 229, quantidade: 10 }, 20, 'Adicionar', 100)).toBe('Adicionar\nR$\u00a04.580,00');
    expect(rotuloAdicionar({ price: 29.9, quantidade: 1 }, 1, 'Adicionar', 50)).toBe('Adicionar');
    jest.restoreAllMocks();
  });
});
