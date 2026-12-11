/**
 * Rótulo de embalagem para exibição. A API manda o template em minúsculas
 * ("unidade", "cartela com 40 unidades") — aqui só sobe a primeira letra, igual em
 * todas as telas (card, detalhe, carrinho, revisão, busca).
 */
export function pkgLabel(label: string): string {
  const s = label.replace(/\s+/g, ' ').trim();
  return s.charAt(0).toUpperCase() + s.slice(1);
}
