/**
 * Service de filtros do catálogo — re-exporta o client axios compartilhado.
 * Mantém a fronteira do módulo (queries/logic importam daqui).
 */
export { getFiltros, getFiltrosPreview } from '@/services/catalog';
