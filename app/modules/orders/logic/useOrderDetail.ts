import { useMemo } from 'react';

import { useOrderQuery } from '../queries/pedidos';
import type { ApiPedidoDetalhe } from '../types';
import { mapDetalhe, type OrderDetailView } from './mapPedido';

export type OrderDetailLogic = {
  order: OrderDetailView | undefined;
  /** Detalhe cru da API — necessário p/ "repetir pedido" (`original_id`, `quantidades`). */
  raw: ApiPedidoDetalhe | undefined;
  items: OrderDetailView['items'];
  resumo: OrderDetailView['resumo'] | undefined;
  pipeline: OrderDetailView['pipeline'] | undefined;
  isLoading: boolean;
  isError: boolean;
};

export function useOrderDetail(id: number): OrderDetailLogic {
  const refYear = new Date().getFullYear();
  const query = useOrderQuery(id);

  const order = useMemo(
    () => (query.data ? mapDetalhe(query.data, refYear) : undefined),
    [query.data, refYear],
  );

  return {
    order,
    raw: query.data,
    items: order?.items ?? [],
    resumo: order?.resumo,
    pipeline: order?.pipeline,
    isLoading: query.isPending,
    isError: query.isError,
  };
}
