/**
 * Service do detalhe de produto — fonte de dados da tela interna.
 *
 * Delega ao client axios compartilhado (`services/catalog.ts#getProduto`, que bate
 * em `GET /api/produtos/{id}` e devolve a forma de recurso `Produto` com
 * `Categoria`, `Fotos[]`, `Quantidades[]` e `description`). A logic mapeia
 * `Produto → ProductDetail` (forma da view). Trocar a fonte é trocar só este
 * arquivo — query e logic não mudam.
 */
import { getProduto } from '@/services/catalog';
import type { Produto } from '@/types/catalog';

export function getProductDetail(id: number): Promise<Produto> {
  return getProduto(id);
}
