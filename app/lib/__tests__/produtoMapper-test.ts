/**
 * Mapper compartilhado catálogo/busca/recomendação testado em isolamento:
 * `Produto` (API) → `Product` (view). Cobre promo (derivado de `prev_price`),
 * single (uma única embalagem) e exclusivo (ADR 0015/#121) — inclusive produto
 * aberto (sem o campo, ou `false`), que precisa manter o comportamento atual.
 */
import { mapProdutoToProduct } from '@/lib/produtoMapper';
import type { Produto } from '@/types/catalog';

const produto = (overrides: Partial<Produto> = {}): Produto => ({
  id: 764,
  title: 'Adesivo Aranha G Preta',
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos diversos', slug: 'adesivos-diversos', status_id: 1 },
  fotos: [{ id: 1, url: 'https://img/1.png' }],
  quantidades: [{ id: 10, price: 24.9, quantidade: 10, label: 'Embalagem c/ 10' }],
  ...overrides,
});

describe('mapProdutoToProduct', () => {
  it('mapeia id, título, tag, embalagens e imagem', () => {
    const product = mapProdutoToProduct(produto());
    expect(product.id).toBe(764);
    expect(product.title).toBe('Adesivo Aranha G Preta');
    expect(product.tag).toBe('Adesivos diversos');
    expect(product.pkgs).toEqual([{ id: 10, label: 'Embalagem c/ 10', price: 24.9, prev: undefined, quantidade: 10 }]);
    expect(product.img).toEqual({ uri: 'https://img/1.png' });
  });

  it('thumb usa thumb_url da primeira foto e cai na url original quando não há miniatura', () => {
    const comThumb = produto({ fotos: [{ id: 1, url: 'https://img/1.png', thumb_url: 'https://img/t/1.jpg' }] });
    expect(mapProdutoToProduct(comThumb).thumb).toEqual({ uri: 'https://img/t/1.jpg' });
    expect(mapProdutoToProduct(produto()).thumb).toEqual({ uri: 'https://img/1.png' });
    expect(mapProdutoToProduct(produto({ fotos: [] })).thumb).toBeUndefined();
  });

  it('images traz todas as fotos com url, na ordem (#105)', () => {
    const p = produto({ fotos: [{ id: 1, url: 'https://img/1.png' }, { id: 2, url: null }, { id: 3, url: 'https://img/3.png' }] });
    expect(mapProdutoToProduct(p).images).toEqual([{ uri: 'https://img/1.png' }, { uri: 'https://img/3.png' }]);
  });

  it('promo é derivado de haver prev_price em alguma embalagem', () => {
    expect(mapProdutoToProduct(produto()).promo).toBe(false);
    expect(
      mapProdutoToProduct(
        produto({ quantidades: [{ id: 10, price: 24.9, prev_price: 29.0, quantidade: 10, label: 'Embalagem c/ 10' }] }),
      ).promo,
    ).toBe(true);
  });

  it('produto sem o campo exclusivo (aberto) mapeia exclusivo=false — comportamento atual intacto', () => {
    expect(mapProdutoToProduct(produto()).exclusivo).toBe(false);
  });

  it('produto explicitamente não-exclusivo mapeia exclusivo=false', () => {
    expect(mapProdutoToProduct(produto({ exclusivo: false })).exclusivo).toBe(false);
  });

  it('produto exclusivo mapeia exclusivo=true', () => {
    expect(mapProdutoToProduct(produto({ exclusivo: true })).exclusivo).toBe(true);
  });
});
