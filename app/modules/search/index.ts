/**
 * Busca — API pública do módulo.
 * O presenter consome a logic; query e service são detalhes internos.
 */
export { useSearch } from '@/modules/search/logic/useSearch';
export type { Search, SearchMode } from '@/modules/search/logic/useSearch';
export { useRecentSearches } from '@/modules/search/logic/useRecentSearches';
export type { RecentSearches } from '@/modules/search/logic/useRecentSearches';
