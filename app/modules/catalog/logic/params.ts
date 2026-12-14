/**
 * Seams puros da logic do catálogo — testáveis sem render.
 *
 * (a) `buildProdutosParams`: a seleção da listagem (categoria/ordenação/filtros)
 *     vira `ProdutosParams` da API.
 * (b) `mapProdutoToProduct` (re-exportado de `@/lib/produtoMapper`): a forma da
 *     API (`Produto`) vira a forma da view (`Product`). O presenter nunca vê
 *     `Produto`. Vive em `lib/` por ser compartilhado com o módulo de busca.
 */
import type { ProdutosParams } from '@/types/catalog';

export { mapProdutoToProduct } from '@/lib/produtoMapper';

export type CatalogSelection = {
  categoriaId?: number;
  sortLabel: string;
  filtros: Record<string, string[]>;
};

const PER_PAGE = 20;

/**
 * Mapeamento de ordenação (rótulos do SortMenu):
 * - "Nome · A–Z" → default do backend (title asc) → sem param.
 * - "Lançamentos" → `scope=lancamentos`.
 * - "Menor preço" / "Maior preço" → `sort=preco` / `sort=-preco` (#106).
 * Busca fica fora deste escopo: `search` nunca é enviado.
 */
export const SORT_PARAM: Record<string, ProdutosParams['sort']> = {
  'Menor preço': 'preco',
  'Maior preço': '-preco',
};
export const SORT_PADRAO = 'Nome · A–Z';

export function buildProdutosParams(selection: CatalogSelection): ProdutosParams {
  const { categoriaId, sortLabel, filtros } = selection;
  const hasFiltros = Object.values(filtros).some((opcoes) => opcoes.length > 0);

  return {
    categoriaId,
    scope: sortLabel === 'Lançamentos' ? 'lancamentos' : undefined,
    sort: SORT_PARAM[sortLabel],
    filtros: hasFiltros ? filtros : undefined,
    perPage: PER_PAGE,
  };
}
