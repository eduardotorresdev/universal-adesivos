/**
 * Mapper de detalhe testado em isolamento: `Produto` (API) → `ProductDetail`
 * (forma da view). Garante o seam que o presenter consome — embalagens, galeria
 * e descrição prontas, sem lógica de render.
 */
import { mapProdutoToProductDetail } from '@/modules/product/logic/mapper';
import type { Produto } from '@/types/catalog';

const produto = (overrides: Partial<Produto> = {}): Produto => ({
  id: 764,
  title: 'Adesivo Aranha G Preta',
  description: 'Adesivo refletivo de alta durabilidade.',
  categoria_id: 1,
  categoria: { id: 1, title: 'Adesivos diversos', slug: 'adesivos-diversos', status_id: 1 },
  fotos: [
    { id: 1, url: 'https://img/1.png' },
    { id: 2, url: 'https://img/2.png' },
  ],
  quantidades: [
    { id: 10, price: 24.9, prev_price: 29.0, quantidade: 10, label: 'Embalagem c/ 10' },
    { id: 11, price: 2.9, quantidade: 1, label: 'Unidade' },
  ],
  ...overrides,
});

describe('mapProdutoToProductDetail', () => {
  it('mapeia título, categoria (tag), embalagens, galeria e descrição', () => {
    const detail = mapProdutoToProductDetail(produto());

    expect(detail.id).toBe(764);
    expect(detail.title).toBe('Adesivo Aranha G Preta');
    expect(detail.tag).toBe('Adesivos diversos');
    expect(detail.pkgs).toEqual([
      { id: 10, label: 'Embalagem c/ 10', price: 24.9, prev: 29.0, quantidade: 10 },
      { id: 11, label: 'Unidade', price: 2.9, prev: undefined, quantidade: 1 },
    ]);
    expect(detail.images).toEqual([{ uri: 'https://img/1.png' }, { uri: 'https://img/2.png' }]);
    expect(detail.description).toBe('Adesivo refletivo de alta durabilidade.');
  });

  it('descrição null vira undefined (seção omitida)', () => {
    expect(mapProdutoToProductDetail(produto({ description: null })).description).toBeUndefined();
  });

  it('descrição vazia/em branco vira undefined', () => {
    expect(mapProdutoToProductDetail(produto({ description: '   ' })).description).toBeUndefined();
  });

  it('categoria ausente vira tag vazia', () => {
    expect(mapProdutoToProductDetail(produto({ categoria: undefined })).tag).toBe('');
  });

  it('filtra fotos sem url da galeria', () => {
    const detail = mapProdutoToProductDetail(
      produto({ fotos: [{ id: 1, url: null }, { id: 2, url: 'https://img/2.png' }] }),
    );
    expect(detail.images).toEqual([{ uri: 'https://img/2.png' }]);
  });

  it('coleções ausentes (quantidades/fotos null) viram pkgs e galeria vazios', () => {
    const detail = mapProdutoToProductDetail(
      produto({ quantidades: undefined as never, fotos: undefined as never }),
    );
    expect(detail.pkgs).toEqual([]);
    expect(detail.images).toEqual([]);
  });

  it('coleções vazias viram pkgs e galeria vazios', () => {
    const detail = mapProdutoToProductDetail(produto({ quantidades: [], fotos: [] }));
    expect(detail.pkgs).toEqual([]);
    expect(detail.images).toEqual([]);
  });

  it('produto exclusivo mapeia exclusivo=true', () => {
    expect(mapProdutoToProductDetail(produto({ exclusivo: true })).exclusivo).toBe(true);
  });

  it('produto sem o campo exclusivo (aberto) mapeia exclusivo=false — comportamento atual intacto', () => {
    expect(mapProdutoToProductDetail(produto()).exclusivo).toBe(false);
  });

  it('produto explicitamente não-exclusivo mapeia exclusivo=false', () => {
    expect(mapProdutoToProductDetail(produto({ exclusivo: false })).exclusivo).toBe(false);
  });
});
