/**
 * Service de categorias do catálogo — re-exporta o client axios compartilhado.
 * Mantém a fronteira do módulo (queries/logic importam daqui, não de fora).
 */
export { getCategorias } from '@/services/catalog';
