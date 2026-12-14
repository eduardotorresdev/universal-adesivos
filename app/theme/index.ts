/** Design system Universal Adesivos — ponto único de acesso aos tokens. */
import { colors } from './colors';
import { fontSize, fontWeight, leading, tracking, textStyle } from './typography';
import { spacing } from './spacing';
import { radius } from './radius';
import { shadows } from './shadows';

export const theme = {
  colors,
  fontSize,
  fontWeight,
  leading,
  tracking,
  spacing,
  radius,
  shadows,
} as const;

export { colors, fontSize, fontWeight, leading, tracking, textStyle, spacing, radius, shadows };
export * from './colors';
export * from './typography';
export * from './spacing';
export * from './radius';
export * from './shadows';
export * from './button';

export type Theme = typeof theme;
