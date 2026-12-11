/** Tipos do módulo Recomendação — forma da API e forma da view (ADR 0012). */
import type { Product } from '@/mocks/products';
import type { Produto } from '@/types/catalog';

/** Item como a API devolve — o card ainda na forma do catálogo (`Produto`). */
export type RawRecomendacao = {
  recomendacao_id: number;
  produto: Produto;
};

export type ConsultaRecomendacoesResponse = {
  recomendacoes: RawRecomendacao[];
};

/** Item na forma da view — o card já mapeado para `Product`. */
export type RecommendationView = {
  recomendacaoId: number;
  product: Product;
};
