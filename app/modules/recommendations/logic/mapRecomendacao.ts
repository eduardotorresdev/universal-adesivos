/** `RawRecomendacao` (forma da API) → `RecommendationView` (card), via o mesmo
 *  mapper do catálogo (o `produto` já vem na forma `Produto`). */
import { mapProdutoToProduct } from '@/lib/produtoMapper';
import type { RawRecomendacao, RecommendationView } from '../types';

export function mapRecomendacao(raw: RawRecomendacao): RecommendationView {
  return {
    recomendacaoId: raw.recomendacao_id,
    product: mapProdutoToProduct(raw.produto),
  };
}
