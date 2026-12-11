import { buildPedidoPayload } from '@/modules/checkout/logic/buildPedidoPayload';
import type { CartLineView } from '@/modules/cart';

const linha = (variacoes: CartLineView['variacoes']): CartLineView => ({
  produto_id: 9,
  quantidade_produto_id: 3,
  qty: 3,
  pkgIndex: 0,
  product: { id: 9, title: 'Faixa', tag: '', pkgs: [{ id: 3, label: 'Un', price: 10 }] },
  variacoes,
});

describe('buildPedidoPayload com variante', () => {
  it('manda versão/cor no rótulo de opcoes e nada além de opcoes/quantidade', () => {
    const p = buildPedidoPayload([linha([{ opcoes: ['KSS / Vermelho'], quantidade: 3, variante: { versao: 'KSS' } }])], {}, true);
    expect(p.produtos[0].variacoes).toEqual([{ opcoes: ['KSS / Vermelho'], quantidade: 3 }]);
  });

  it('linha sem variação não ganha o campo', () => {
    expect(buildPedidoPayload([linha(null)], {}, true).produtos[0]).not.toHaveProperty('variacoes');
  });
});
