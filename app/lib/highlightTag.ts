/**
 * Precedência da tag de destaque de produto (card + interna): quando mais de
 * uma condição bate, só a de maior prioridade aparece — Exclusivo > Promoção >
 * Lançamento (ADR 0015, issue #123). Função pura, sem dependência de UI, para
 * ser testável em isolamento e compartilhada entre `ProductCard` e a tela
 * interna do produto (`lib/` — regra promote-to-lib: >1 consumidor).
 */
export type HighlightTag = 'exclusivo' | 'promo' | 'lanc';

export type HighlightFlags = {
  exclusivo?: boolean;
  promo?: boolean;
  lanc?: boolean;
};

/** Resolve qual tag mostrar; `null` quando nenhuma condição bate. */
export function resolveHighlightTag({ exclusivo, promo, lanc }: HighlightFlags): HighlightTag | null {
  if (exclusivo) return 'exclusivo';
  if (promo) return 'promo';
  if (lanc) return 'lanc';
  return null;
}
