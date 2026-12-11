/**
 * Tipografia — portado de `ua.css`. Usa a fonte nativa do sistema
 * (-apple-system no iOS, Roboto no Android), sem fontes custom.
 */
import { Platform, TextStyle } from 'react-native';

export const fontSize = {
  '2xs': 11,
  xs: 12.5,
  sm: 13.5,
  md: 14.5,
  base: 15.5,
  lg: 17,
  xl: 19,
  '2xl': 22,
  '3xl': 26,
} as const;

export const fontWeight = {
  regular: '400',
  medium: '500',
  semibold: '600',
  bold: '700',
  extrabold: '800',
} as const;

// Multiplicadores de entrelinha (line-height = size * leading)
export const leading = {
  tight: 1.15,
  snug: 1.3,
  normal: 1.45,
  relaxed: 1.6,
} as const;

export const tracking = {
  tight: -0.3,
  normal: 0,
  wide: 0.4,
} as const;

export type FontSizeToken = keyof typeof fontSize;
export type FontWeightToken = keyof typeof fontWeight;
export type LeadingToken = keyof typeof leading;

type TextStyleOpts = {
  size?: FontSizeToken | number;
  weight?: FontWeightToken;
  leading?: LeadingToken;
  tracking?: keyof typeof tracking;
  color?: string;
};

/** Helper para compor um TextStyle a partir dos tokens. */
export function textStyle(opts: TextStyleOpts = {}): TextStyle {
  const size = typeof opts.size === 'number' ? opts.size : fontSize[opts.size ?? 'base'];
  const lh = opts.leading ? Math.round(size * leading[opts.leading]) : undefined;
  return {
    fontSize: size,
    fontWeight: fontWeight[opts.weight ?? 'regular'] as TextStyle['fontWeight'],
    ...(lh ? { lineHeight: lh } : null),
    ...(opts.tracking ? { letterSpacing: tracking[opts.tracking] } : null),
    ...(opts.color ? { color: opts.color } : null),
  };
}

// Fonte do sistema explícita (útil quando precisamos nomear)
export const systemFont = Platform.select({ ios: undefined, default: undefined });
