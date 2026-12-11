import { derivePipeline, toneFromStatus } from '../logic/pipeline';
import type { StatusEvento } from '../types';

const REF_YEAR = 2026;

const evento = (para: StatusEvento['para'], created_at: string, de: StatusEvento['de'] = null): StatusEvento => ({
  de,
  para,
  created_at,
});

describe('derivePipeline', () => {
  it('status_confirmado_mapeia_para_passo_0_nao_entregue', () => {
    const view = derivePipeline('confirmado', [], REF_YEAR);
    expect(view.active).toBe(0);
    expect(view.delivered).toBe(false);
    expect(view.cancelled).toBe(false);
  });

  it('status_em_separacao_mapeia_para_passo_1', () => {
    const view = derivePipeline('em_separacao', [], REF_YEAR);
    expect(view.active).toBe(1);
  });

  it('status_separado_mapeia_para_passo_2', () => {
    const view = derivePipeline('separado', [], REF_YEAR);
    expect(view.active).toBe(2);
  });

  it('status_entregue_mapeia_para_passo_3_e_delivered_true', () => {
    const view = derivePipeline('entregue', [], REF_YEAR);
    expect(view.active).toBe(3);
    expect(view.delivered).toBe(true);
  });

  it('status_cancelado_fica_off_pipeline_active_menos_1_e_cancelled_true', () => {
    const view = derivePipeline('cancelado', [], REF_YEAR);
    expect(view.active).toBe(-1);
    expect(view.cancelled).toBe(true);
  });

  it('times_deriva_do_evento_de_nascimento_para_o_passo_0', () => {
    const eventos = [evento('confirmado', '2026-05-28T14:32:00')];
    const view = derivePipeline('confirmado', eventos, REF_YEAR);
    expect(view.times[0]).toBe('28 mai · 14:32');
  });

  it('times_usa_o_primeiro_evento_quando_status_e_revisitado', () => {
    const eventos = [
      evento('confirmado', '2026-05-01T09:00:00'),
      evento('separado', '2026-05-02T10:00:00', 'confirmado'),
      evento('em_separacao', '2026-05-03T11:00:00', 'separado'),
      evento('separado', '2026-05-04T12:00:00', 'em_separacao'),
    ];
    const view = derivePipeline('separado', eventos, REF_YEAR);
    expect(view.times[2]).toBe('02 mai · 10:00');
  });

  it('passo_pulado_nao_ganha_time_mas_active_o_cobre', () => {
    const eventos = [
      evento('confirmado', '2026-05-01T09:00:00'),
      evento('separado', '2026-05-02T10:00:00', 'confirmado'),
    ];
    const view = derivePipeline('separado', eventos, REF_YEAR);
    expect(view.times[1]).toBeUndefined();
    expect(view.active).toBe(2);
  });

  it('historico_vazio_gera_times_vazio', () => {
    const view = derivePipeline('confirmado', [], REF_YEAR);
    expect(view.times).toEqual({});
  });
});

describe('toneFromStatus', () => {
  it('tone_done_para_entregue', () => {
    expect(toneFromStatus('entregue')).toBe('done');
  });

  it('tone_danger_para_cancelado', () => {
    expect(toneFromStatus('cancelado')).toBe('danger');
  });

  it('tone_progress_para_confirmado_em_separacao_e_separado', () => {
    expect(toneFromStatus('confirmado')).toBe('progress');
    expect(toneFromStatus('em_separacao')).toBe('progress');
    expect(toneFromStatus('separado')).toBe('progress');
  });
});
