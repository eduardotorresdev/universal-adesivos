import { serializeParams } from '@/services/serializeParams';

describe('serializeParams', () => {
  it('serializa filtros aninhados como brackets de array do Laravel', () => {
    expect(serializeParams({ filtros: { marca_moto: ['honda', 'yamaha'] } })).toBe(
      'filtros[marca_moto][]=honda&filtros[marca_moto][]=yamaha',
    );
  });

  it('omite undefined e null (params opcionais ausentes)', () => {
    expect(serializeParams({ categoria_id: undefined, categoria_slug: null, page: 1 })).toBe(
      'page=1',
    );
  });

  it('serializa escalar e array', () => {
    expect(serializeParams({ sort: 'codigo', ids: [1, 2] })).toBe('sort=codigo&ids[]=1&ids[]=2');
  });

  it('codifica os valores', () => {
    expect(serializeParams({ search: 'a b' })).toBe('search=a%20b');
  });
});
