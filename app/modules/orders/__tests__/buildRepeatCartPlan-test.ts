import { buildRepeatCartPlan, planRepeatFetches } from '../logic/buildRepeatCartPlan';
import type { ApiPedidoItem } from '../types';
import type { Produto } from '@/types/catalog';

// `quantidades.id` do pedido é uma linha-snapshot própria (produto_type=PedidoProduto),
// nunca a mesma linha viva do produto — por isso os ids diferem de propósito (10 vs 4890)
// nos fixtures abaixo. A identidade estável entre pedido e produto vivo é `quantidade_tipo_id`.
const item = (overrides: Partial<ApiPedidoItem> = {}): ApiPedidoItem => ({
  id: 1,
  title: 'Adesivo Aranha G Preta',
  quantidade: 2,
  price: 49.8,
  original_id: 764,
  categoria_id: 3,
  quantidades: { id: 10, price: 24.9, quantidade: 10, quantidade_tipo_id: 1, label: 'Embalagem c/ 10' },
  fotos: { id: 5, url: 'https://cdn/produto.jpg' },
  ...overrides,
});

const produto = (overrides: Partial<Produto> = {}): Produto => ({
  id: 764,
  title: 'Adesivo Aranha G Preta',
  categoria_id: 3,
  categoria: { id: 3, title: 'Adesivos diversos', slug: 'adesivos-diversos', status_id: 1 },
  fotos: [{ id: 5, url: 'https://cdn/produto.jpg' }],
  quantidades: [{ id: 4890, price: 24.9, quantidade: 10, quantidade_tipo_id: 1, label: 'Embalagem c/ 10' }],
  ...overrides,
});

describe('planRepeatFetches', () => {
  it('separa itens com original_id (buscáveis) dos sem produto (já sumidos)', () => {
    const itens = [item({ id: 1, original_id: 764 }), item({ id: 2, original_id: null })];
    const { targets, skippedNoProduct } = planRepeatFetches(itens);

    expect(targets).toEqual([{ produtoId: 764, item: itens[0] }]);
    expect(skippedNoProduct).toEqual([itens[1]]);
  });
});

describe('repetir pedido ignora brinde', () => {
  it('planRepeatFetches não busca a linha brinde', () => {
    const itens = [item({ id: 1 }), item({ id: 2, original_id: 98, price: 0, brinde: true })];
    const { targets, skippedNoProduct } = planRepeatFetches(itens);
    expect(targets.map((t) => t.item.id)).toEqual([1]);
    expect(skippedNoProduct).toEqual([]);
  });

  it('buildRepeatCartPlan pula a linha brinde (não vira item pago)', () => {
    const { lines, skipped } = buildRepeatCartPlan([
      { item: item(), produto: produto() },
      { item: item({ id: 2, brinde: true }), produto: produto() },
    ]);
    expect(lines).toHaveLength(1);
    expect(skipped).toEqual([]);
  });
});

describe('buildRepeatCartPlan', () => {
  it('T1 caminho feliz: embalagem congelada existe no produto atual', () => {
    const it1 = item({ quantidade: 2 });
    const it2 = item({ id: 2, quantidade: 5, original_id: 765 });
    const { lines, skipped } = buildRepeatCartPlan([
      { item: it1, produto: produto() },
      { item: it2, produto: produto({ id: 765 }) },
    ]);

    expect(lines).toHaveLength(2);
    expect(lines[0]).toEqual({
      product: expect.objectContaining({ id: 764 }),
      quantidade_produto_id: 4890,
      quantidade: 2,
      changedPkg: false,
    });
    expect(skipped).toEqual([]);
  });

  it('T2 produto sumido (original_id null) não chega a este passo — coberto por planRepeatFetches', () => {
    const itens = [item({ original_id: null })];
    const { targets } = planRepeatFetches(itens);
    expect(targets).toEqual([]);
  });

  it('T3 produto 404 (fetch retornou null) vai para skipped', () => {
    const it1 = item();
    const { lines, skipped } = buildRepeatCartPlan([{ item: it1, produto: null }]);

    expect(lines).toEqual([]);
    expect(skipped).toEqual([it1]);
  });

  it('T4 embalagem substituída: escolhe a de quantidade mais próxima da congelada', () => {
    const it1 = item({ quantidades: { id: 999, price: 24.9, quantidade: 10, quantidade_tipo_id: 1, label: 'Embalagem c/ 10' } });
    const p = produto({
      quantidades: [
        { id: 20, price: 5, quantidade: 5, quantidade_tipo_id: 3, label: 'Embalagem c/ 5' },
        { id: 21, price: 9, quantidade: 12, quantidade_tipo_id: 4, label: 'Embalagem c/ 12' },
      ],
    });
    const { lines } = buildRepeatCartPlan([{ item: it1, produto: p }]);

    expect(lines).toHaveLength(1);
    expect(lines[0].changedPkg).toBe(true);
    expect(lines[0].quantidade_produto_id).toBe(21); // |12-10|=2 < |5-10|=5
  });

  it('T5 embalagem substituída — sem info de quantidade congelada, escolhe a primeira', () => {
    const it1 = item({ quantidades: undefined });
    const p = produto({
      quantidades: [
        { id: 20, price: 5, quantidade: 5, label: 'Embalagem c/ 5' },
        { id: 21, price: 9, quantidade: 12, label: 'Embalagem c/ 12' },
      ],
    });
    const { lines } = buildRepeatCartPlan([{ item: it1, produto: p }]);

    expect(lines[0].changedPkg).toBe(true);
    expect(lines[0].quantidade_produto_id).toBe(20);
  });

  it('T6 produto vivo sem embalagem gera skip defensivo', () => {
    const it1 = item();
    const p = produto({ quantidades: [] });
    const { lines, skipped } = buildRepeatCartPlan([{ item: it1, produto: p }]);

    expect(lines).toEqual([]);
    expect(skipped).toEqual([it1]);
  });

  it('T7 quantidade do pedido é preservada na linha', () => {
    const it1 = item({ quantidade: 7 });
    const { lines } = buildRepeatCartPlan([{ item: it1, produto: produto() }]);

    expect(lines[0].quantidade).toBe(7);
  });

  it('T8 mistura: feliz + 404 gera 1 line e 1 skipped', () => {
    const feliz = item({ id: 1 });
    const sumido = item({ id: 2 });
    const { lines, skipped } = buildRepeatCartPlan([
      { item: feliz, produto: produto() },
      { item: sumido, produto: null },
    ]);

    expect(lines).toHaveLength(1);
    expect(skipped).toEqual([sumido]);
  });

  it('T9 pureza: mesma entrada duas vezes gera a mesma saída, sem mutar a entrada', () => {
    const resolved = [{ item: item(), produto: produto() }];
    const snapshot = JSON.parse(JSON.stringify(resolved));

    const first = buildRepeatCartPlan(resolved);
    const second = buildRepeatCartPlan(resolved);

    expect(first).toEqual(second);
    expect(resolved).toEqual(snapshot);
  });
});
