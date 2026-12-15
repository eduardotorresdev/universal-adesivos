import { api } from '@/services/api';
import { ApiCollectionResponse, ApiPaginatedResponse, ApiResourceResponse } from '@/types/api';
import {
  Banner,
  Barra,
  FiltroCatalogo,
  FiltrosPreview,
  FiltrosPreviewParams,
  Produto,
  ProdutosPage,
  ProdutosParams,
} from '@/types/catalog';

export async function getBanners() {
  const response = await api.get<ApiCollectionResponse<Banner>>('/api/banners');
  return response.data.data;
}

export async function getFiltros() {
  const response = await api.get<ApiCollectionResponse<FiltroCatalogo>>('/api/categorias/facetas');
  return response.data.data;
}

export async function getFiltrosPreview(params?: FiltrosPreviewParams) {
  const response = await api.get<ApiResourceResponse<FiltrosPreview>>('/api/categorias/contagens', {
    params: {
      categoria_id: params?.categoriaId,
      categoria_slug: params?.categoriaSlug,
      search: params?.search,
      sort: params?.sort,
      scope: params?.scope,
      filtros: params?.filtros,
      preview_limit: params?.previewLimit,
    },
  });

  return response.data.data;
}

export async function getProdutos(params?: ProdutosParams): Promise<ProdutosPage> {
  const response = await api.get<ApiPaginatedResponse<Produto>>('/api/produtos', {
    params: {
      categoria_id: params?.categoriaId,
      categoria_slug: params?.categoriaSlug,
      search: params?.search,
      sort: params?.sort,
      scope: params?.scope,
      filtros: params?.filtros,
      page: params?.page,
      per_page: params?.perPage,
    },
  });

  return response.data;
}

export async function getProduto(id: number) {
  const response = await api.get<ApiResourceResponse<Produto>>(`/api/produtos/${id}`);
  return response.data.data;
}

/** Árvore do cliente. Erro ou formato inesperado → `null`: o app volta ao catálogo por filtros. */
/** Barra Marca › Modelo › Ano no contexto da listagem. Servidor sem o endpoint (antigo): null, sem barra. */
export async function getBarras(params: FiltrosPreviewParams): Promise<Barra | null> {
  try {
    const response = await api.get<ApiResourceResponse<Barra>>('/api/categorias/barras', {
      params: { categoria_id: params.categoriaId, search: params.search, scope: params.scope, filtros: params.filtros },
    });
    return response.data?.data ?? null;
  } catch {
    return null;
  }
}
