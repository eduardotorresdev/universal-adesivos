import {
  buildProdutosParams,
  mapProdutoToProduct,
  SORT_PADRAO,
  type CatalogSelection,
} from '@/modules/catalog/logic/params';
import { sortOptions } from '@/mocks/filters';
import type { Produto } from '@/types/catalog';

describe('buildProdutosParams', () => {
  const base: CatalogSelection = { categoriaId: undefined, sortLabel: 'Nome · A–Z', filtros: {} };

  it('Nome · A–Z (padrão) → sem sort nem scope (default title asc)', () => {
    const params = buildProdutosParams(base);
    expect(params.sort).toBeUndefined();
    expect(params.scope).toBeUndefined();
  });

  it('Lançamentos → scope=lancamentos', () => {
    expect(buildProdutosParams({ ...base, sortLabel: 'Lançamentos' }).scope).toBe('lancamentos');
  });

  // #106: antes eram no-op e a lista não mudava.
  it('Menor preço → sort=preco; Maior preço → sort=-preco', () => {
    expect(buildProdutosParams({ ...base, sortLabel: 'Menor preço' })).toMatchObject({ sort: 'preco', scope: undefined });
    expect(buildProdutosParams({ ...base, sortLabel: 'Maior preço' }).sort).toBe('-preco');
  });

  it('"Relevantes" não é mais opção do menu (era igual ao A–Z)', () => {
    expect(sortOptions).not.toContain('Relevantes');
    expect(sortOptions).toEqual(expect.arrayContaining([SORT_PADRAO, 'Menor preço', 'Maior preço', 'Lançamentos']));
  });

  it('filtros vazio é omitido; com seleção é enviado', () => {
    expect(buildProdutosParams({ ...base, filtros: { tipo_produto: [] } }).filtros).toBeUndefined();
    expect(buildProdutosParams({ ...base, filtros: { cor: ['vermelho'] } }).filtros).toEqual({
      cor: ['vermelho'],
    });
  });

  it('categoria undefined p/ "Todos tipos"', () => {
    expect(buildProdutosParams(base).categoriaId).toBeUndefined();
    expect(buildProdutosParams({ ...base, categoriaId: 5 }).categoriaId).toBe(5);
  });

  it('search nunca é incluído (fora de escopo)', () => {
    expect('search' in buildProdutosParams(base)).toBe(false);
  });
});

describe('mapProdutoToProduct', () => {
  const produto = (over: Partial<Produto> = {}): Produto => ({
    id: 1,
    title: 'Produto',
    categoria_id: 2,
    categoria: { id: 2, title: 'Capas', slug: 'capas', status_id: 1 },
    fotos: [{ id: 9, url: 'https://x/1.png' }],
    quantidades: [{ id: 3, price: 10, prev_price: 12, quantidade: 1, label: 'Unidade' }],
    ...over,
  });

  it('tag vem de categoria.title', () => {
    expect(mapProdutoToProduct(produto()).tag).toBe('Capas');
  });

  it('pkgs mapeiam label/price/prev', () => {
    expect(mapProdutoToProduct(produto()).pkgs).toEqual([
      { id: 3, label: 'Unidade', price: 10, prev: 12, quantidade: 1 },
    ]);
  });

  it('prev undefined e promo false quando prev_price é null', () => {
    const mapped = mapProdutoToProduct(
      produto({ quantidades: [{ id: 3, price: 10, prev_price: null, quantidade: 1, label: 'Un' }] }),
    );
    expect(mapped.pkgs[0].prev).toBeUndefined();
    expect(mapped.promo).toBe(false);
  });

  it('img é o uri da primeira foto; undefined sem fotos', () => {
    expect(mapProdutoToProduct(produto()).img).toEqual({ uri: 'https://x/1.png' });
    expect(mapProdutoToProduct(produto({ fotos: [] })).img).toBeUndefined();
  });

  it('promo/single derivados das quantidades; lanc omitido', () => {
    const mapped = mapProdutoToProduct(produto());
    expect(mapped.promo).toBe(true);
    expect(mapped.single).toBe(true);
    expect(mapped.lanc).toBeUndefined();
  });
});
