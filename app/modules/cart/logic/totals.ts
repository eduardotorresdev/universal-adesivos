/**
 * Totais do carrinho — a **função pura testável** (o seam de apresentação).
 * Fonte única para carrinho, revisão e sucesso. `subtotal`/`economia` derivam dos
 * itens; `desconto` é injetado pela borda (servidor logado, preview do `validacoes`
 * no guest). `total = max(0, subtotal − desconto)` — `economia` NÃO entra no total
 * (é o "de/por", não um abatimento; ver ADR 0010).
 */
import type { CartLineView, CartTotais } from '../types';

/** Arredonda para 2 casas (centavos), evitando ruído de ponto flutuante. */
function money(v: number): number {
  return Math.round(v * 100) / 100;
}

export function computeCartTotals(
  itens: CartLineView[],
  opts: { desconto?: number } = {},
): CartTotais {
  let subtotal = 0;
  let economia = 0;
  let quantidadeTotal = 0;

  for (const l of itens) {
    const pkg = l.product.pkgs[l.pkgIndex];
    const price = pkg?.price ?? 0;
    subtotal += price * l.qty;
    if (pkg?.prev != null && pkg.prev > price) {
      economia += (pkg.prev - price) * l.qty;
    }
    quantidadeTotal += l.qty;
  }

  subtotal = money(subtotal);
  const desconto = money(Math.max(0, opts.desconto ?? 0));

  return {
    itens_count: itens.length,
    quantidade_total: quantidadeTotal,
    subtotal,
    economia: money(economia),
    desconto,
    total: money(Math.max(0, subtotal - desconto)),
  };
}
