import type { ProdutosPage } from '@/types/catalog';

/**
 * Página de produtos entregue pela camada de dados do catálogo — a forma
 * paginada canônica da API (`{ data: Produto[], meta }`, de `@/types/catalog`).
 * O service devolve `Produto` (forma da API); a logic mapeia `Produto → Product`
 * (forma da view) no seam de `logic/useCatalogProducts.ts`.
 */
export type CatalogPage = ProdutosPage;
