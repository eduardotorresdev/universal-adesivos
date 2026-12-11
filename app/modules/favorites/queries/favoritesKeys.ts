/**
 * Chaves React Query do módulo favoritos. O cache é o store compartilhado entre
 * as 3 telas (home/detalhe/aba) — sem Context provider. Duas fontes, duas chaves:
 * `server` = lista do Cliente (`GET /api/favoritos`); `guest` = buffer local de ids.
 */
export const favoritesKeys = {
  server: ['favoritos', 'server'] as const,
  guest: ['favoritos', 'guest'] as const,
};
