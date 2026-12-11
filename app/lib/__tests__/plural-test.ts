import { contarItens, plural } from '@/lib/plural';

describe('plural', () => {
  it('usa o singular só para 1', () => {
    expect(contarItens(1)).toBe('1 item');
    expect(contarItens(0)).toBe('0 itens');
    expect(contarItens(3)).toBe('3 itens');
  });

  it('aceita qualquer par de formas', () => {
    expect(plural(2, 'pedido', 'pedidos')).toBe('2 pedidos');
  });
});
