/**
 * Chaves React Query do detalhe de produto. Keyed pelo `id`, então cada produto
 * tem seu cache próprio. Local ao módulo — sobe p/ `lib/` se outro módulo passar
 * a usar.
 */
export const productKeys = {
  detail: (id: number) => ['product', 'detail', id] as const,
};
