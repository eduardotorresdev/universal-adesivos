import { tiposProduto } from '@/modules/catalog/logic/useTiposProduto';
import type { FiltroCatalogo } from '@/types/catalog';

const filtro = (slug: string, options: string[]): FiltroCatalogo => ({
  id: 1,
  slug,
  label: slug,
  tipo: 'catalogo',
  render_type: 'default',
  options: options.map((o, i) => ({ id: i, slug: o, label: o.toUpperCase(), children: [] })),
  groups: [],
});

describe('tiposProduto', () => {
  it('devolve só as opções do filtro tipo_produto', () => {
    const defs = [filtro('cor', ['vermelho']), filtro('tipo_produto', ['adesivos', 'capas'])];
    expect(tiposProduto(defs)).toEqual([
      { slug: 'adesivos', label: 'ADESIVOS' },
      { slug: 'capas', label: 'CAPAS' },
    ]);
  });

  it('sem o filtro, lista vazia', () => {
    expect(tiposProduto([filtro('cor', ['vermelho'])])).toEqual([]);
  });
});
