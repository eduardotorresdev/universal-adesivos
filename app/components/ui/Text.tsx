/** Texto base do design system — aplica tokens de tipografia/cor. */
import React from 'react';
import { Text as RNText, TextProps as RNTextProps } from 'react-native';
import { colors, textStyle, FontSizeToken, FontWeightToken, LeadingToken } from '@/theme';

export type TextProps = RNTextProps & {
  size?: FontSizeToken | number;
  weight?: FontWeightToken;
  leading?: LeadingToken;
  tracking?: 'tight' | 'normal' | 'wide';
  color?: string;
};

export function Text({ size, weight, leading, tracking, color, style, ...rest }: TextProps) {
  return (
    <RNText
      {...rest}
      style={[
        textStyle({ size, weight, leading, tracking, color: color ?? colors.fg }),
        style,
      ]}
    />
  );
}

export default Text;
