/**
 * Service do catálogo — fonte de dados da listagem de produtos.
 *
 * Delega ao client axios compartilhado (`services/catalog.ts#getProdutos`, que
 * traduz `ProdutosParams` camelCase → query params snake_case e devolve a forma
 * paginada `{ data, meta }` da API). A logic monta o `ProdutosParams` e mapeia
 * `Produto → Product` (forma da view). Trocar a fonte de dados é trocar só este
 * arquivo — query e logic não mudam.
 */
import { getArvores, getProdutos, getProdutosDoNo } from '@/services/catalog';
import type { ProdutosPage, ProdutosParams } from '@/types/catalog';

export { getArvores, getProdutosDoNo };

export function getCatalogProdutos(params: ProdutosParams): Promise<ProdutosPage> {
  return getProdutos(params);
}
