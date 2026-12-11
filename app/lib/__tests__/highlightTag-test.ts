/**
 * Precedência da tag de destaque (card + interna) testada em isolamento: só a
 * de maior prioridade aparece quando mais de uma condição bate — Exclusivo >
 * Promoção > Lançamento (ADR 0015, issue #123).
 */
import { resolveHighlightTag } from '@/lib/highlightTag';

describe('resolveHighlightTag', () => {
  it('nenhuma condição bate → null', () => {
    expect(resolveHighlightTag({})).toBeNull();
    expect(resolveHighlightTag({ exclusivo: false, promo: false, lanc: false })).toBeNull();
  });

  it('só exclusivo → exclusivo', () => {
    expect(resolveHighlightTag({ exclusivo: true })).toBe('exclusivo');
  });

  it('só promo → promo', () => {
    expect(resolveHighlightTag({ promo: true })).toBe('promo');
  });

  it('só lanc → lanc', () => {
    expect(resolveHighlightTag({ lanc: true })).toBe('lanc');
  });

  it('exclusivo + promo → exclusivo vence', () => {
    expect(resolveHighlightTag({ exclusivo: true, promo: true })).toBe('exclusivo');
  });

  it('exclusivo + lanc → exclusivo vence', () => {
    expect(resolveHighlightTag({ exclusivo: true, lanc: true })).toBe('exclusivo');
  });

  it('promo + lanc → promo vence (comportamento pré-existente preservado)', () => {
    expect(resolveHighlightTag({ promo: true, lanc: true })).toBe('promo');
  });

  it('exclusivo + promo + lanc → exclusivo vence sobre todos', () => {
    expect(resolveHighlightTag({ exclusivo: true, promo: true, lanc: true })).toBe('exclusivo');
  });
});
