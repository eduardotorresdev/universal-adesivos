import { activeTipoLabel, selectTipo } from '@/modules/catalog/logic/useCatalogCategorias';

const tipos = [
  { slug: 'adesivos', label: 'Adesivos' },
  { slug: 'capas', label: 'Capas' },
];

describe('CategoryBar ↔ filtro tipo_produto', () => {
  it('chip ativo segue a seleção do filtro', () => {
    expect(activeTipoLabel(tipos, {})).toBe('Todos tipos');
    expect(activeTipoLabel(tipos, { tipo_produto: ['capas'] })).toBe('Capas');
    // Vários tipos escolhidos no drawer: nenhum chip representa a seleção.
    expect(activeTipoLabel(tipos, { tipo_produto: ['capas', 'adesivos'] })).toBe('');
  });

  it('tocar num chip troca só o tipo e preserva os outros filtros', () => {
    const filtros = { tipo_produto: ['capas', 'adesivos'], cor: ['vermelho'] };
    expect(selectTipo(tipos, filtros, 'Adesivos')).toEqual({ tipo_produto: ['adesivos'], cor: ['vermelho'] });
  });

  it('"Todos tipos" remove só o filtro de tipo', () => {
    expect(selectTipo(tipos, { tipo_produto: ['capas'], cor: ['vermelho'] }, 'Todos tipos')).toEqual({
      cor: ['vermelho'],
    });
  });
});
