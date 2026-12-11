import { useMemo } from 'react';

import { useAuth } from '@/providers/AuthProvider';

import { useOrdersQuery } from '../queries/pedidos';
import { mapResumoToCard, type OrderCardView } from './mapPedido';

export type OrdersListLogic = {
  orders: OrderCardView[];
  isLoading: boolean;
  isError: boolean;
  isEmpty: boolean;
  /** Visitante: não há pedidos a buscar (a API responderia 401) — a tela convida a entrar. */
  isGuest: boolean;
  refetch: () => void;
};

export function useOrdersList(): OrdersListLogic {
  const refYear = new Date().getFullYear();
  const { status } = useAuth();
  const isGuest = status === 'guest';
  const query = useOrdersQuery({ enabled: status === 'authenticated' });

  const orders = useMemo(
    () => (query.data ?? []).map((p) => mapResumoToCard(p, refYear)),
    [query.data, refYear],
  );

  return {
    orders,
    isLoading: !isGuest && query.isPending,
    isError: !isGuest && query.isError,
    isEmpty: !isGuest && !query.isPending && !query.isError && orders.length === 0,
    isGuest,
    refetch: query.refetch,
  };
}
