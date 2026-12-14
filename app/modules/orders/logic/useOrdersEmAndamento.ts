import { useAuth } from '@/providers/AuthProvider';

import { useOrdersQuery } from '../queries/pedidos';
import type { PedidoStatusValue } from '../types';

const ENCERRADOS: PedidoStatusValue[] = ['entregue', 'cancelado'];

/**
 * Pedidos em andamento do Cliente logado (não entregues nem cancelados), para o badge
 * da aba Pedidos (#110). Reusa a mesma query da listagem: criar pedido já a invalida
 * (`useCheckout`) e o React Query refaz ao voltar o app para o foco. Visitante: 0.
 */
export function useOrdersEmAndamento(): number {
  const { status } = useAuth();
  const autenticado = status === 'authenticated';
  const { data } = useOrdersQuery({ enabled: autenticado });
  if (!autenticado || !data) return 0;
  return data.filter((p) => !ENCERRADOS.includes(p.status)).length;
}
