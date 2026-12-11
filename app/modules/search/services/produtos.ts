/**
 * Service da busca — fonte de dados dos resultados de busca de produtos.
 *
 * Delega ao mesmo client axios do catálogo (`services/catalog.ts#getProdutos`),
 * que traduz `ProdutosParams` camelCase → query params snake_case (`search`,
 * `per_page`, `page`) e devolve a forma paginada `{ data, meta }`. A busca é só o
 * catálogo com `search` preenchido — trocar a fonte é trocar só este arquivo.
 */
import { getProdutos } from '@/services/catalog';
import type { ProdutosPage, ProdutosParams } from '@/types/catalog';

export function getSearchProdutos(params: ProdutosParams): Promise<ProdutosPage> {
  return getProdutos(params);
}
