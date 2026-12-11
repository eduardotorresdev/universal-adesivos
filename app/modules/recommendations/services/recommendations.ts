/**
 * Service de Recomendação — endpoints reais aninhados sob carrinho (ADR 0012,
 * emenda 2026-07-03). Não é `/api/recomendacoes` (esse é o CRUD admin).
 */
import { api } from '@/services/api';
import type { ConsultaRecomendacoesResponse } from '../types';

export async function postRecomendacoes(body: {
  produtos: { id: number }[];
  device_id?: string;
}): Promise<ConsultaRecomendacoesResponse> {
  const response = await api.post<ConsultaRecomendacoesResponse>('/api/carrinhos/recomendacoes', body);
  return response.data;
}

export async function postImpressao(body: {
  recomendacao_id: number;
  produto_recomendado_id: number;
  device_id?: string;
}): Promise<void> {
  await api.post('/api/carrinhos/recomendacoes/impressoes', body);
}
