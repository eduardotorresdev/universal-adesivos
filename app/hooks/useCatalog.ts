import { useQuery } from '@tanstack/react-query';

import { queryKeys } from '@/lib/queryKeys';
import {
  getBanners,
  getCategorias,
  getFiltros,
  getFiltrosPreview,
  getProduto,
  getProdutos,
} from '@/services/catalog';
import { FiltrosPreviewParams, ProdutosParams } from '@/types/catalog';

export function useBanners() {
  return useQuery({
    queryKey: queryKeys.banners,
    queryFn: getBanners,
  });
}

export function useCategorias() {
  return useQuery({
    queryKey: queryKeys.categorias,
    queryFn: getCategorias,
  });
}

export function useFiltros() {
  return useQuery({
    queryKey: queryKeys.filtros,
    queryFn: getFiltros,
  });
}

export function useFiltrosPreview(params?: FiltrosPreviewParams) {
  return useQuery({
    queryKey: queryKeys.filtrosPreview(params),
    queryFn: () => getFiltrosPreview(params),
  });
}

export function useProdutos(params?: ProdutosParams) {
  return useQuery({
    queryKey: queryKeys.produtos(params),
    queryFn: () => getProdutos(params),
  });
}

export function useProduto(id: number) {
  return useQuery({
    queryKey: queryKeys.produto(id),
    queryFn: () => getProduto(id),
    enabled: Number.isFinite(id),
  });
}
