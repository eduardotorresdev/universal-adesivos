import type { PedidoStatusValue, StatusEvento } from '../types';
import { formatEventStamp } from './format';

export const PIPELINE: PedidoStatusValue[] = ['confirmado', 'em_separacao', 'separado', 'entregue'];

export type PipelineView = {
  cancelled: boolean;
  /** Índice do passo atual; entregue = 3; cancelado = -1. */
  active: number;
  delivered: boolean;
  /** Passo → data do primeiro evento que o atingiu. */
  times: Record<number, string>;
};

export function derivePipeline(
  status: PedidoStatusValue,
  eventos: StatusEvento[],
  refYear: number,
): PipelineView {
  const cancelled = status === 'cancelado';
  const active = PIPELINE.indexOf(status);
  const delivered = status === 'entregue';

  const times: Record<number, string> = {};
  PIPELINE.forEach((step, i) => {
    const ev = eventos.find((e) => e.para === step);
    if (ev) times[i] = formatEventStamp(ev.created_at, refYear);
  });

  return { cancelled, active, delivered, times };
}

export function toneFromStatus(s: PedidoStatusValue): 'progress' | 'done' | 'danger' {
  if (s === 'entregue') return 'done';
  if (s === 'cancelado') return 'danger';
  return 'progress';
}
