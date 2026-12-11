import { api } from '@/services/api';
import type { ApiCollectionResponse, ApiResourceResponse } from '@/types/api';
import type { ApiPedidoDetalhe, ApiPedidoResumo } from '../types';

export async function getPedidos(): Promise<ApiPedidoResumo[]> {
  const { data } = await api.get<ApiCollectionResponse<ApiPedidoResumo>>('/api/pedidos');
  return data.data;
}

export async function getPedido(id: number): Promise<ApiPedidoDetalhe> {
  const { data } = await api.get<ApiResourceResponse<ApiPedidoDetalhe>>(`/api/pedidos/${id}`);
  return data.data;
}
