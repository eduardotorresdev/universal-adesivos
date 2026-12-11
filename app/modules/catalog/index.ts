/**
 * Catálogo — API pública do módulo.
 * Presenters consomem a logic; query e service são detalhes internos do módulo.
 */
export { useCatalogProducts } from '@/modules/catalog/logic/useCatalogProducts';
export type { CatalogProducts } from '@/modules/catalog/logic/useCatalogProducts';

export { useCatalogCategorias } from '@/modules/catalog/logic/useCatalogCategorias';
export type { CatalogCategorias } from '@/modules/catalog/logic/useCatalogCategorias';

export { useCatalogFilters } from '@/modules/catalog/logic/useCatalogFilters';
export type { CatalogFilters } from '@/modules/catalog/logic/useCatalogFilters';

export { useTiposProduto } from '@/modules/catalog/logic/useTiposProduto';
export type { TipoProduto } from '@/modules/catalog/logic/useTiposProduto';
