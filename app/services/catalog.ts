import { api } from '@/services/api';
import { ApiCollectionResponse, ApiPaginatedResponse, ApiResourceResponse } from '@/types/api';
import {
  Banner,
  ArvoreTipo,
  Categoria,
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

export async function getCategorias() {
  const response = await api.get<Categoria[] | ApiCollectionResponse<Categoria>>('/api/categorias');

  if (Array.isArray(response.data)) {
    return response.data;
  }

  return response.data.data;
}

export async function getFiltros() {
  const response = await api.get<ApiCollectionResponse<FiltroCatalogo>>('/api/filtros');
  return response.data.data;
}

export async function getFiltrosPreview(params?: FiltrosPreviewParams) {
  const response = await api.get<ApiResourceResponse<FiltrosPreview>>('/api/filtros/previews', {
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

/** Árvore do cliente. Servidor sem a Fase 3a (404/erro/formato inesperado) → `null`: o app volta ao catálogo por filtros. */
export async function getArvores(): Promise<ArvoreTipo[] | null> {
  try {
    const response = await api.get<ApiCollectionResponse<ArvoreTipo>>('/api/categorias/arvores');
    return Array.isArray(response.data?.data) ? response.data.data : null;
  } catch {
    return null;
  }
}

/** Produtos de um nó da árvore (`tipo_id` restringe marca/modelo ao caminho Tipo › …). */
export async function getProdutosDoNo(id: number, params: { tipoId?: number; page?: number; perPage?: number }): Promise<ProdutosPage> {
  const response = await api.get<ApiPaginatedResponse<Produto>>(`/api/categorias/${id}/produtos`, {
    params: { tipo_id: params.tipoId, page: params.page, per_page: params.perPage },
  });
  return response.data;
}
