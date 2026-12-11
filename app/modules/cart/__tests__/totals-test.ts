/**
 * Totais puros (`computeCartTotals`) — o seam de apresentação testado sem render.
 * Cobre o clamp do total, a separação economia × desconto e o caso sem cupom.
 */
import type { CartLineView } from '@/modules/cart/types';
import { computeCartTotals } from '@/modules/cart/logic/totals';

function line(price: number, qty: number, prev?: number): CartLineView {
  return {
    produto_id: 1,
    quantidade_produto_id: 10,
    qty,
    pkgIndex: 0,
    product: { id: 1, title: 't', tag: '', pkgs: [{ id: 10, label: 'x', price, prev }] },
  };
}

describe('computeCartTotals', () => {
  it('U1 total = subtotal − desconto, com clamp em 0', () => {
    const itens = [line(10, 2)]; // subtotal 20
    expect(computeCartTotals(itens, { desconto: 5 }).total).toBeCloseTo(15);
    // desconto > subtotal → total 0 (nunca negativo)
    expect(computeCartTotals(itens, { desconto: 50 }).total).toBe(0);
  });

  it('U2 economia é separada e NÃO entra no total', () => {
    const itens = [line(8, 1, 10)]; // subtotal 8, economia 2
    const totais = computeCartTotals(itens, { desconto: 0 });
    expect(totais.economia).toBeCloseTo(2);
    expect(totais.total).toBeCloseTo(8); // economia não abate o total
  });

  it('U3 sem cupom → desconto 0 e total = subtotal', () => {
    const itens = [line(24.9, 3)];
    const totais = computeCartTotals(itens);
    expect(totais.desconto).toBe(0);
    expect(totais.total).toBeCloseTo(totais.subtotal);
    expect(totais.subtotal).toBeCloseTo(74.7);
  });

  it('U4 desconto não afeta economia nem subtotal', () => {
    const itens = [line(8, 1, 10)];
    const semDesc = computeCartTotals(itens, { desconto: 0 });
    const comDesc = computeCartTotals(itens, { desconto: 3 });
    expect(comDesc.subtotal).toBeCloseTo(semDesc.subtotal);
    expect(comDesc.economia).toBeCloseTo(semDesc.economia);
    expect(comDesc.total).toBeCloseTo(semDesc.total - 3);
  });

  it('itens_count e quantidade_total refletem as linhas', () => {
    const totais = computeCartTotals([line(5, 2), line(3, 1)]);
    expect(totais.itens_count).toBe(2);
    expect(totais.quantidade_total).toBe(3);
  });
});

describe('variações no carrinho (#180)', () => {
  const { applyCartOp } = require('../logic/useCart');
  const { EMPTY_CART, mapBufferToView, viewToBuffer, viewToValidacaoProdutos, bufferToSyncItens } = require('../logic/mapper');
  const grupos = [{ nome: 'Cor', valores: ['Azul', 'Preto'] }];
  const product = { id: 7, title: 'Adesivo', tag: '', pkgs: [{ id: 70, label: 'un', price: 10 }], variacoes: grupos };

  it('upsert com detalhamento substitui a linha e a quantidade vira a soma', () => {
    const um = applyCartOp(EMPTY_CART, {
      type: 'upsert',
      input: { product, quantidade_produto_id: 70, variacoes: [{ opcoes: ['Azul'], quantidade: 2 }] },
    });
    const dois = applyCartOp(um, {
      type: 'upsert',
      input: {
        product,
        quantidade_produto_id: 70,
        variacoes: [
          { opcoes: ['Azul'], quantidade: 1 },
          { opcoes: ['Preto'], quantidade: 3 },
        ],
      },
    });

    expect(dois.itens).toHaveLength(1);
    expect(dois.itens[0].qty).toBe(4);
    expect(dois.itens[0].variacoes).toHaveLength(2);
  });

  it('o buffer do convidado guarda grupos e detalhamento, e os payloads os levam', () => {
    const view = applyCartOp(EMPTY_CART, {
      type: 'upsert',
      input: { product, quantidade_produto_id: 70, variacoes: [{ opcoes: ['Preto'], quantidade: 2 }] },
    });
    const buffer = viewToBuffer(view);
    const devolta = mapBufferToView(buffer);

    expect(devolta.itens[0].variacoes).toEqual([{ opcoes: ['Preto'], quantidade: 2 }]);
    expect(devolta.itens[0].product.variacoes).toEqual(grupos);
    expect(viewToValidacaoProdutos(devolta.itens)[0].variacoes).toEqual([{ opcoes: ['Preto'], quantidade: 2 }]);
    expect(bufferToSyncItens(buffer)[0].variacoes).toEqual([{ opcoes: ['Preto'], quantidade: 2 }]);
  });

  it('linha sem variação não ganha a chave nos payloads', () => {
    const simples = { ...product, variacoes: [] };
    const view = applyCartOp(EMPTY_CART, { type: 'upsert', input: { product: simples, quantidade_produto_id: 70, quantidade: 2 } });
    expect(viewToValidacaoProdutos(view.itens)[0]).toEqual({ id: 7, quantidade: 2, quantidade_produto: { id: 70 } });
  });
});
