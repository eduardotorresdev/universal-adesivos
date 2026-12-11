import type { ProdutosParams } from '@/types/catalog';

/**
 * Chaves React Query da busca. Keyed pelos `params` (que carregam o termo), então
 * cada termo tem seu cache próprio. Local ao módulo — sobe p/ `lib/` se outro
 * módulo passar a usar.
 */
export const searchKeys = {
  produtos: (params: ProdutosParams) => ['search', 'produtos', params] as const,
};
