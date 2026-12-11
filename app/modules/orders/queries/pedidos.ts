import { useQuery } from '@tanstack/react-query';

import { getPedido, getPedidos } from '../services/pedidos';
import { ordersKeys } from './ordersKeys';

export function useOrdersQuery({ enabled = true }: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: ordersKeys.list,
    queryFn: getPedidos,
    enabled,
  });
}

export function useOrderQuery(id: number) {
  return useQuery({
    queryKey: ordersKeys.detail(id),
    queryFn: () => getPedido(id),
    enabled: Number.isFinite(id),
  });
}
