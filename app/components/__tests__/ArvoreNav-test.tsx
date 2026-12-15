/** Categorização v2: barra Marca › Modelo › Ano em abas, com contagem, aba ativa e o caminho. */
import React from 'react';
import { fireEvent, render } from '@testing-library/react-native';
import { ArvoreNav } from '@/components/ui/ArvoreNav';
import type { Barra } from '@/types/catalog';

const barra: Barra = {
  linhas: [
    { faceta: 'marca_moto', rotulo: 'Marca', opcoes: [{ slug: null, label: 'Todas', total: 29, ativo: false }, { slug: 'aurora', label: 'Aurora', total: 12, ativo: true }] },
    { faceta: 'modelo_moto', rotulo: 'Modelo', opcoes: [{ slug: null, label: 'Todos', total: 12, ativo: true }, { slug: 'centauro', label: 'Centauro', total: 4, ativo: false }] },
  ],
  caminho: [{ faceta: 'marca_moto', slug: 'aurora', label: 'Aurora' }],
  filtros_extras: true,
};

describe('ArvoreNav', () => {
  it('uma linha por nível com rótulo e contagem; a aba ativa é anunciada; o caminho começa no tipo', () => {
    const { getByTestId, getByLabelText, getByText } = render(<ArvoreNav barra={barra} tipo="Protetores" onEscolher={jest.fn()} />);

    expect(getByText('MARCA')).toBeTruthy();
    expect(getByText('MODELO')).toBeTruthy();
    expect(getByLabelText('Marca Aurora, 12 produtos').props.accessibilityState).toEqual({ selected: true });
    expect(getByLabelText('Modelo Centauro, 4 produtos').props.accessibilityState).toEqual({ selected: false });
    expect(getByTestId('arvore-caminho')).toHaveTextContent('Protetores › Aurora');
  });

  it('tocar numa aba escolhe o nível; "Todas" manda null', () => {
    const onEscolher = jest.fn();
    const { getByTestId } = render(<ArvoreNav barra={barra} tipo="Protetores" onEscolher={onEscolher} />);

    fireEvent.press(getByTestId('barra-modelo_moto-centauro'));
    fireEvent.press(getByTestId('barra-marca_moto-todos'));
    expect(onEscolher.mock.calls).toEqual([['modelo_moto', 'centauro'], ['marca_moto', null]]);
  });

  it('sem barra (nenhum tipo ou servidor antigo) não desenha nada', () => {
    expect(render(<ArvoreNav barra={null} onEscolher={jest.fn()} />).toJSON()).toBeNull();
  });
});
