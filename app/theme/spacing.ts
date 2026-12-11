/** Escala de espaçamento — portado de `ua.css` (--ua-space-*). */
export const spacing = {
  1: 4,
  2: 8,
  3: 12,
  4: 16,
  6: 24,
} as const;

export type SpacingToken = keyof typeof spacing;
