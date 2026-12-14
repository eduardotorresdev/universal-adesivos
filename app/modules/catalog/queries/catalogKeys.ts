import type { FiltrosPreviewParams, ProdutosParams } from '@/types/catalog';

/**
 * Chaves React Query do módulo catálogo.
 * Module-local: a chave nasce aqui; se uma query passar a ser usada por outro
 * módulo, ela (e a chave) sobem para `lib/`. As keys de listagem/preview são
 * função dos params (o React Query faz hash estrutural), então mudar a seleção
 * refetcha.
 */
export const catalogKeys = {
  all: ['catalog'] as const,
  produtos: (params: ProdutosParams) => ['catalog', 'produtos', params] as const,
  filtros: ['catalog', 'filtros'] as const,
  arvore: ['catalog', 'arvore'] as const,
  produtosDoNo: (id: number, tipoId?: number, sort?: string) => ['catalog', 'no', id, tipoId, sort] as const,
  filtrosPreview: (params: FiltrosPreviewParams) =>
    ['catalog', 'filtros', 'preview', params] as const,
  categorias: ['catalog', 'categorias'] as const,
};
