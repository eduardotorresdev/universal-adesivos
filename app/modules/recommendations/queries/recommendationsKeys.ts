/**
 * Chaves React Query de Recomendação. A assinatura ordena os ids do carrinho —
 * estável independente da ordem de adição (mesma cesta = mesma key a F5,
 * espelha a rotação determinística do servidor por janela).
 */
export function cartSignature(produtoIds: number[]): string {
  return [...produtoIds].sort((a, b) => a - b).join(',');
}

export const recommendationsKeys = {
  all: ['recommendations'] as const,
  forCart: (produtoIds: number[]) => ['recommendations', cartSignature(produtoIds)] as const,
};
