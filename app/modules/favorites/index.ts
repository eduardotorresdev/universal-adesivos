/**
 * API pública do módulo favoritos — exporta só as logic (queries/services são
 * internos). Ver `docs/adr/0006-favoritos-buffer-convidado-merge-no-login.md`.
 */
export { useFavorites } from '@/modules/favorites/logic/useFavorites';
export type { FavoritesLogic } from '@/modules/favorites/logic/useFavorites';
export { useFavoritesList } from '@/modules/favorites/logic/useFavoritesList';
export type { FavoritesListLogic } from '@/modules/favorites/logic/useFavoritesList';
export { useFavoritesMerge, useFavoritesReset } from '@/modules/favorites/logic/merge';
