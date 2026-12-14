/**
 * `mapBrinde` / `mapApiCartToView` — derive do brinde a partir do `GET /carrinhos`
 * (#90). Testes puros do conjunto travado no plano (a–d.3, g): brinde ganho e
 * progresso derivados do servidor (sem constante local), clamp do ratio,
 * coexistência ganho+progresso e regressão zero no cupom/totais do fluxo #84.
 */
import type { Produto } from '@/types/catalog';
import { mapApiCartToView, mapBrinde } from '@/modules/cart/logic/mapper';
import type { ApiCartResponse } from '@/modules/cart/types';

const produtoBrinde: Produto = {
  id: 42,
  title: 'Chaveiro Brinde',
  categoria_id: 3,
  fotos: [{ id: 9, url: 'https://img/42.png' }],
  quantidades: [{ id: 88, price: 0, quantidade: 1, label: 'Unidade' }],
};

const itemAranha = {
  produto: {
    id: 764,
    title: 'Adesivo Aranha',
    categoria_id: 1,
    fotos: [{ id: 1, url: 'https://img/764.png' }],
    quantidades: [{ id: 10, price: 24.9, prev_price: 29, quantidade: 10, label: 'Embalagem c/ 10' }],
  } as Produto,
  quantidade: 3,
  embalagem: { id: 10, price: 24.9, prev_price: 29, quantidade: 10, label: 'Embalagem c/ 10' },
  alteracao: null,
};

/** Base sem brinde — subtotal BRUTO 190 p/ os cálculos de ratio. */
function baseCart(overrides: Partial<ApiCartResponse> = {}): ApiCartResponse {
  return {
    id: 1,
    status: 'aberto',
    updated_at: null,
    itens: [itemAranha],
    totais: { itens_count: 1, quantidade_total: 3, subtotal: 190 },
    tem_alteracoes: false,
    ...overrides,
  };
}

describe('mapBrinde (puro)', () => {
  it('a. extrai o brinde ganho do GET /carrinhos', () => {
    const view = mapBrinde(
      baseCart({ brinde: { brinde_id: 7, nome: 'Chaveiro', produto: produtoBrinde, quantidade: 1 } }),
    );
    expect(view.ganho).not.toBeNull();
    expect(view.ganho!.brindeId).toBe(7);
    expect(view.ganho!.product.id).toBe(42);
    expect(view.ganho!.quantidade).toBe(1);
  });

  it('b. progresso/falta derivam do servidor, sem constante local', () => {
    const proximo = { brinde_id: 9, nome: 'Boné', meta: 250, falta: 60, produto: produtoBrinde, quantidade: 1 };
    const view = mapBrinde(baseCart({ totais: { itens_count: 1, quantidade_total: 3, subtotal: 190, proximo_brinde: proximo } }));
    expect(view.progresso!.meta).toBe(250);
    expect(view.progresso!.falta).toBe(60);
    expect(view.progresso!.ratio).toBeCloseTo(190 / 250); // ≈ 0.76

    // Mudar a meta no input muda o ratio → prova que não há giftGoal hardcoded.
    const outra = mapBrinde(baseCart({ totais: { itens_count: 1, quantidade_total: 3, subtotal: 190, proximo_brinde: { ...proximo, meta: 380 } } }));
    expect(outra.progresso!.ratio).toBeCloseTo(190 / 380);
  });

  it('c. esconde a barra quando não há proximo_brinde', () => {
    expect(mapBrinde(baseCart()).progresso).toBeNull();
    expect(mapBrinde(baseCart({ totais: { itens_count: 1, quantidade_total: 3, subtotal: 190, proximo_brinde: null } })).progresso).toBeNull();
  });

  it('d. linha ganha presente quando brinde != null; ausente quando null', () => {
    expect(mapBrinde(baseCart({ brinde: { brinde_id: 7, nome: 'Chaveiro', produto: produtoBrinde, quantidade: 1 } })).ganho).not.toBeNull();
    expect(mapBrinde(baseCart({ brinde: null })).ganho).toBeNull();
    expect(mapBrinde(baseCart()).ganho).toBeNull();
  });

  it('d.2 ratio faz clamp em 1 quando subtotal >= meta', () => {
    const view = mapBrinde(
      baseCart({ totais: { itens_count: 1, quantidade_total: 3, subtotal: 300, proximo_brinde: { brinde_id: 9, nome: 'Boné', meta: 250, falta: 0, produto: produtoBrinde, quantidade: 1 } } }),
    );
    expect(view.progresso!.ratio).toBe(1);
  });

  it('d.3 ganho e progresso coexistem (ganhou A, faltando p/ B)', () => {
    const view = mapBrinde(
      baseCart({
        brinde: { brinde_id: 7, nome: 'Chaveiro', produto: produtoBrinde, quantidade: 1 },
        totais: { itens_count: 1, quantidade_total: 3, subtotal: 190, proximo_brinde: { brinde_id: 9, nome: 'Boné', meta: 250, falta: 60, produto: produtoBrinde, quantidade: 1 } },
      }),
    );
    expect(view.ganho).not.toBeNull();
    expect(view.progresso).not.toBeNull();
    expect(view.ganho!.brindeId).toBe(7);
    expect(view.progresso!.brindeId).toBe(9);
  });
});

describe('mapApiCartToView — regressão (g)', () => {
  // #154: limite mensal — o servidor diz qual brinde o cliente já ganhou este mês.
  it('h. brinde_ja_ganho_no_mes vira jaGanhoNoMes com o produto; ausente → null', () => {
    const view = mapBrinde({
      totais: { subtotal: 300, brinde_ja_ganho_no_mes: { brinde_id: 7, nome: 'Caixa de grampo', produto: produtoBrinde } },
    });
    expect(view.jaGanhoNoMes).toEqual(expect.objectContaining({ brindeId: 7 }));
    expect(view.jaGanhoNoMes?.product.title).toBe('Chaveiro Brinde');
    expect(mapBrinde({ totais: { subtotal: 300 } }).jaGanhoNoMes).toBeNull();
  });

  it('g. adicionar o bloco brinde não altera cupom/desconto/itens', () => {
    const semBrinde = mapApiCartToView(
      baseCart({ cupom: { codigo: 'DESC10', tipo: 'percent' }, totais: { itens_count: 1, quantidade_total: 3, subtotal: 190, desconto: 19, total: 171 } }),
    );
    const comBrinde = mapApiCartToView(
      baseCart({
        cupom: { codigo: 'DESC10', tipo: 'percent' },
        totais: { itens_count: 1, quantidade_total: 3, subtotal: 190, desconto: 19, total: 171, proximo_brinde: { brinde_id: 9, nome: 'Boné', meta: 250, falta: 60, produto: produtoBrinde, quantidade: 1 } },
        brinde: { brinde_id: 7, nome: 'Chaveiro', produto: produtoBrinde, quantidade: 1 },
      }),
    );

    // Campos do fluxo #84 idênticos com ou sem brinde.
    expect(comBrinde.cupom).toEqual(semBrinde.cupom);
    expect(comBrinde.desconto).toBe(semBrinde.desconto);
    expect(comBrinde.itens).toEqual(semBrinde.itens);

    // O bloco brinde é aditivo (só ele muda).
    expect(semBrinde.brinde).toEqual({ ganho: null, progresso: null, jaGanhoNoMes: null });
    expect(comBrinde.brinde.ganho!.brindeId).toBe(7);
    expect(comBrinde.brinde.progresso!.brindeId).toBe(9);
  });
});
