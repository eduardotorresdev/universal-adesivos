/**
 * Detalhe de produto — API pública do módulo.
 * O presenter consome a logic; query, service e mapper são detalhes internos.
 */
export { useProductDetail } from '@/modules/product/logic/useProductDetail';
export type { ProductDetailLogic } from '@/modules/product/logic/useProductDetail';
export type { ProductDetail } from '@/modules/product/logic/mapper';
