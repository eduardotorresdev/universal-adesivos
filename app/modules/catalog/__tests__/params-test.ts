import {
  buildProdutosParams,
  mapProdutoToProduct,
  type CatalogSelection,
} from '@/modules/catalog/logic/params';
import type { Produto } from '@/types/catalog';

describe('buildProdutosParams', () => {
  const base: CatalogSelection = { categoriaId: undefined, sortLabel: 'Relevantes', filtros: {} };

  it('Relevantes → sem sort nem scope (default title asc)', () => {
    const params = buildProdutosParams(base);
    expect(params.sort).toBeUndefined();
    expect(params.scope).toBeUndefined();
  });

  it('Nome · A–Z → default (sem sort)', () => {
    expect(buildProdutosParams({ ...base, sortLabel: 'Nome · A–Z' }).sort).toBeUndefined();
  });

  it('Lançamentos → scope=lancamentos', () => {
    expect(buildProdutosParams({ ...base, sortLabel: 'Lançamentos' }).scope).toBe('lancamentos');
  });

  it('Menor/Maior preço são no-op', () => {
    expect(buildProdutosParams({ ...base, sortLabel: 'Menor preço' }).scope).toBeUndefined();
    expect(buildProdutosParams({ ...base, sortLabel: 'Menor preço' }).sort).toBeUndefined();
    expect(buildProdutosParams({ ...base, sortLabel: 'Maior preço' }).sort).toBeUndefined();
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
      { id: 3, label: 'Unidade', price: 10, prev: 12 },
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
