/**
 * Assinatura da cesta p/ dedupe de vista do brinde — os ids ordenados do carrinho,
 * estável independente da ordem de adição. Mesma fonte (`cart.itens`) nas duas
 * telas (carrinho ↔ revisão), então a mesma linha ganha não dispara vista dobrada.
 * Espelha `recommendationsKeys.cartSignature` (ids-only: a barra enche sem re-contar
 * impressão a cada tick do stepper).
 */
export function brindeCartSignature(itens: { produto_id: number }[]): string {
  return itens
    .map((l) => l.produto_id)
    .sort((a, b) => a - b)
    .join(',');
}
