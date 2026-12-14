import { useAuth } from '@/providers/AuthProvider';

import { useOrdersQuery } from '../queries/pedidos';
import type { PedidoStatusValue } from '../types';

const ENCERRADOS: PedidoStatusValue[] = ['entregue', 'cancelado'];
/**
 * Só conta pedidos criados nesta janela. A loja quase nunca fecha pedidos no CMS (prod, 13/12:
 * 12 de 34 abertos com mais de 30 dias, um cliente com 11), e sem o corte o badge ficaria alto
 * para sempre com pedidos que, na prática, já foram entregues.
 */
export const JANELA_EM_ANDAMENTO_DIAS = 30;
const DIA_MS = 24 * 60 * 60 * 1000;

/**
 * Pedidos em andamento do Cliente logado (não entregues nem cancelados, criados nos
 * últimos `JANELA_EM_ANDAMENTO_DIAS`), para o badge
 * da aba Pedidos (#110). Reusa a mesma query da listagem: criar pedido já a invalida
 * (`useCheckout`) e o React Query refaz ao voltar o app para o foco. Visitante: 0.
 */
export function useOrdersEmAndamento(): number {
  const { status } = useAuth();
  const autenticado = status === 'authenticated';
  const { data } = useOrdersQuery({ enabled: autenticado });
  if (!autenticado || !data) return 0;
  const desde = Date.now() - JANELA_EM_ANDAMENTO_DIAS * DIA_MS;
  return data.filter((p) => !ENCERRADOS.includes(p.status) && Date.parse(p.created_at) >= desde).length;
}
