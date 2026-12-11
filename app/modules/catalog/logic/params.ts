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
 * - "Relevantes" e "Nome · A–Z" → default do backend (title asc) → sem param.
 * - "Lançamentos" → `scope=lancamentos`.
 * - "Menor preço" / "Maior preço" → NO-OP (backend não ordena por preço).
 * Busca fica fora deste escopo: `search` nunca é enviado.
 */
export function buildProdutosParams(selection: CatalogSelection): ProdutosParams {
  const { categoriaId, sortLabel, filtros } = selection;
  const hasFiltros = Object.values(filtros).some((opcoes) => opcoes.length > 0);

  return {
    categoriaId,
    scope: sortLabel === 'Lançamentos' ? 'lancamentos' : undefined,
    filtros: hasFiltros ? filtros : undefined,
    perPage: PER_PAGE,
  };
}
