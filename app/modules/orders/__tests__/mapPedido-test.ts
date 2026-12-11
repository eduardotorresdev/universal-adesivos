import { mapDetalhe, mapResumoToCard } from '../logic/mapPedido';
import type { ApiPedidoDetalhe, ApiPedidoItem, ApiPedidoResumo } from '../types';

const REF_YEAR = 2026;

const item = (overrides: Partial<ApiPedidoItem> = {}): ApiPedidoItem => ({
  id: 1,
  title: 'Adesivo Aranha G Preta',
  quantidade: 2,
  price: 49.8,
  categoria_id: 3,
  quantidades: { id: 10, price: 24.9, quantidade: 10, label: 'Embalagem c/ 10' },
  fotos: { id: 5, url: 'https://cdn/produto.jpg', thumb_url: 'https://cdn/produto-thumb.jpg' },
  ...overrides,
});

const resumo = (overrides: Partial<ApiPedidoResumo> = {}): ApiPedidoResumo => ({
  id: 100,
  status: 'confirmado',
  status_label: 'Confirmado',
  status_class: 'info',
  valor: 49.8,
  volumes: 2,
  economia: 8.2,
  created_at: '2026-05-28T14:32:00',
  ...overrides,
});

const detalhe = (overrides: Partial<ApiPedidoDetalhe> = {}): ApiPedidoDetalhe => ({
  ...resumo(),
  produtos: [item()],
  status_eventos: [{ de: null, para: 'confirmado', created_at: '2026-05-28T14:32:00' }],
  ...overrides,
});

describe('mapResumoToCard', () => {
  it('resumo_mapeia_status_label_e_tom_para_o_card', () => {
    const card = mapResumoToCard(resumo({ status: 'entregue', status_label: 'Entregue' }), REF_YEAR);
    expect(card.statusLabel).toBe('Entregue');
    expect(card.tone).toBe('done');
  });

  it('resumo_conta_linhas_distintas_como_o_detalhe_nao_volumes', () => {
    const produtos = [item({ id: 1 }), item({ id: 2 })];
    const card = mapResumoToCard(resumo({ volumes: 9, produtos }), REF_YEAR);
    expect(card.count).toBe(2);
  });

  it('resumo_pega_ate_3_thumbs_dos_produtos', () => {
    const produtos = [item({ id: 1 }), item({ id: 2 }), item({ id: 3 }), item({ id: 4 })];
    const card = mapResumoToCard(resumo({ produtos }), REF_YEAR);
    expect(card.thumbs).toHaveLength(3);
  });

  it('resumo_sem_produtos_gera_zero_thumbs', () => {
    const card = mapResumoToCard(resumo({ produtos: undefined }), REF_YEAR);
    expect(card.thumbs).toHaveLength(0);
  });
});

describe('mapDetalhe', () => {
  it('detalhe_marca_linha_brinde', () => {
    const view = mapDetalhe(detalhe({ produtos: [item(), item({ id: 2, price: 0, brinde: true })] }), REF_YEAR);
    expect(view.items.map((i) => i.brinde)).toEqual([false, true]);
  });

  it('detalhe_congela_preco_do_item_do_pedido', () => {
    const view = mapDetalhe(detalhe({ produtos: [item({ quantidade: 2, price: 49.8 })] }), REF_YEAR);
    expect(view.items[0].product.pkgs[0].price).toBe(24.9);
    expect(view.items[0].qty).toBe(2);
  });

  it('detalhe_entregue_mostra_data_do_evento_entregue', () => {
    const view = mapDetalhe(
      detalhe({
        status: 'entregue',
        status_eventos: [
          { de: null, para: 'confirmado', created_at: '2026-05-28T14:32:00' },
          { de: 'confirmado', para: 'entregue', created_at: '2026-05-30T09:00:00' },
        ],
      }),
      REF_YEAR,
    );
    expect(view.resumo.entregue).toBe('30 mai');
  });

  it('detalhe_sem_evento_entregue_mostra_traco', () => {
    const view = mapDetalhe(
      detalhe({ status_eventos: [{ de: null, para: 'confirmado', created_at: '2026-05-28T14:32:00' }] }),
      REF_YEAR,
    );
    expect(view.resumo.entregue).toBe('—');
  });

  it('detalhe_economia_formata_como_menos_reais', () => {
    const view = mapDetalhe(detalhe({ economia: 8.2 }), REF_YEAR);
    expect(view.resumo.economia).toBe('−R$ 8,20');
  });

  it('detalhe_sem_economia_nao_gera_linha', () => {
    const view = mapDetalhe(detalhe({ economia: 0 }), REF_YEAR);
    expect(view.resumo.economia).toBeNull();
  });

  it('detalhe_com_cupom_mostra_subtotal_cupom_e_total_cobrado', () => {
    const view = mapDetalhe(detalhe({ valor: 140, desconto: '14.00', total: 126, cupom_codigo: 'QA10' }), REF_YEAR);
    expect(view.resumo.subtotal).toBe('R$ 140,00');
    expect(view.resumo.cupom).toEqual({ label: 'Cupom QA10', valor: '−R$ 14,00' });
    expect(view.resumo.total).toBe('R$ 126,00');
  });

  it('detalhe_sem_cupom_nao_gera_subtotal_nem_cupom', () => {
    const view = mapDetalhe(detalhe({ valor: 49.8, desconto: 0, total: 49.8 }), REF_YEAR);
    expect(view.resumo.subtotal).toBeNull();
    expect(view.resumo.cupom).toBeNull();
  });
});

describe('total cobrado no card', () => {
  it('usa o total com cupom, não o subtotal', () => {
    expect(mapResumoToCard(resumo({ valor: 140, total: 126 }), REF_YEAR).total).toBe(126);
  });
});
