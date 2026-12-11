import { computePlacement } from '@/components/overlays/Popover';

// Viewport de referência (iPhone 14-ish) usado em todos os cenários.
const win = { width: 390, height: 844 };
const insets = { top: 47, bottom: 34 };
const card = { width: 208, height: 200 };

describe('computePlacement', () => {
  it('abre abaixo do trigger quando há espaço (lado padrão)', () => {
    const anchor = { x: 340, y: 60, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets });
    expect(p.side).toBe('bottom');
    expect(p.top).toBe(60 + 36 + 8); // y + h + sideOffset
  });

  it('flipa para cima quando falta espaço abaixo', () => {
    const anchor = { x: 300, y: 760, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets });
    expect(p.side).toBe('top');
    expect(p.top).toBe(760 - 8 - card.height); // y - sideOffset - cardH
  });

  it('alinhado à direita (end) por padrão, encostando na âncora', () => {
    const anchor = { x: 340, y: 60, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets });
    expect(p.left).toBe(340 + 36 - card.width);
  });

  it('faz shift de colisão para não tocar a borda esquerda', () => {
    const anchor = { x: 8, y: 60, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets, align: 'end' });
    // end puxaria o card para -164; clampa no padding (12).
    expect(p.left).toBe(12);
  });

  it('faz shift de colisão para não tocar a borda direita', () => {
    const anchor = { x: 360, y: 60, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets, align: 'start' });
    expect(p.left).toBe(win.width - 12 - card.width); // 170
  });

  it('o caret segue o centro do trigger mesmo após o shift', () => {
    const anchor = { x: 8, y: 60, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets, align: 'end' });
    // centro do trigger = 26; left clampado em 12 → 26 - 12 = 14 (no limite do canto).
    expect(p.caretLeft).toBe(14);
  });

  it('mantém o caret fora dos cantos arredondados (clamp 14..w-14)', () => {
    const anchor = { x: 360, y: 60, width: 36, height: 36 };
    const p = computePlacement({ anchor, card, win, insets, align: 'end' });
    expect(p.caretLeft).toBeLessThanOrEqual(card.width - 14);
    expect(p.caretLeft).toBeGreaterThanOrEqual(14);
  });

  it('clampa o top para manter o card on-screen quando nenhum lado cabe', () => {
    const tall = { width: 208, height: 900 };
    const anchor = { x: 340, y: 400, width: 36, height: 36 };
    const p = computePlacement({ anchor, card: tall, win, insets });
    expect(p.top).toBeGreaterThanOrEqual(insets.top + 12);
  });
});
