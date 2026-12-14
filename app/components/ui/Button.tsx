/** Botão — portado de `.ua-btn` (ui.jsx). */
import React from 'react';
import { Pressable, View, ViewStyle, StyleProp } from 'react-native';
import { colors, radius } from '@/theme';
import { neutral } from '@/theme/colors';
import { Text } from './Text';
import { Icon } from './Icon';
import { IconName } from './icons';

export type ButtonVariant = 'primary' | 'ghost' | 'dark' | 'danger';
export type ButtonSize = 'default' | 'cta' | 'sm';

export type ButtonProps = {
  label: string;
  onPress?: () => void;
  variant?: ButtonVariant;
  size?: ButtonSize;
  block?: boolean;
  disabled?: boolean;
  /** Ação em andamento: não aceita toque, mas mantém a cor da variante. */
  loading?: boolean;
  icon?: IconName;
  iconRight?: IconName;
  style?: StyleProp<ViewStyle>;
  height?: number;
  testID?: string;
  /** Linhas do rótulo antes de cortar (padrão 1). */
  numberOfLines?: number;
};

const HEIGHTS: Record<ButtonSize, number> = { default: 44, cta: 40, sm: 34 };
/** Medidas usadas por `larguraTextoDoBotao` (lib/precoUnitario): mudou aqui, a conta acompanha. */
export const BUTTON_PADDING_X = 16;
export const BUTTON_ICON = 18;
export const BUTTON_GAP = 8;

export function Button({
  label,
  onPress,
  variant = 'primary',
  size = 'default',
  block,
  disabled,
  loading,
  icon,
  iconRight,
  style,
  height,
  testID,
  numberOfLines = 1,
}: ButtonProps) {
  // Desabilitado em variante sólida: cinza neutro com texto legível. Meia
  // opacidade deixava o rótulo branco ilegível sobre o laranja claro (#177).
  const solidDisabled = !!disabled && !loading && variant !== 'ghost';
  const inert = !!disabled || !!loading;
  const fg = solidDisabled
    ? neutral[700]
    : variant === 'ghost'
      ? colors.fg
      : variant === 'dark'
        ? colors.onSecondary
        : variant === 'danger'
          ? colors.onDanger
          : colors.onPrimary;

  return (
    <Pressable
      testID={testID}
      onPress={inert ? undefined : onPress}
      disabled={inert}
      style={({ pressed }) => [
        {
          height: height ?? HEIGHTS[size],
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'center',
          gap: BUTTON_GAP,
          paddingHorizontal: BUTTON_PADDING_X,
          borderRadius: radius.btn,
          backgroundColor: solidDisabled
            ? colors.border
            : variant === 'ghost'
              ? colors.surface
              : variant === 'dark'
                ? colors.secondary
                : variant === 'danger'
                  ? colors.danger
                  : colors.primary,
          borderWidth: variant === 'ghost' ? 1 : 0,
          borderColor: colors.border,
          opacity: solidDisabled ? 1 : loading ? 0.7 : disabled ? 0.5 : pressed ? 0.9 : 1,
          width: block ? '100%' : undefined,
          alignSelf: block ? 'stretch' : 'flex-start',
        },
        style,
      ]}
    >
      {icon ? (
        <View style={{ flexShrink: 0 }}>
          <Icon name={icon} size={size === 'sm' ? 16 : BUTTON_ICON} color={fg} />
        </View>
      ) : null}
      <Text size="base" weight="semibold" color={fg} numberOfLines={numberOfLines} style={{ flexShrink: 1, textAlign: 'center' }}>
        {label}
      </Text>
      {iconRight ? <Icon name={iconRight} size={size === 'sm' ? 16 : 18} color={fg} /> : null}
    </Pressable>
  );
}

export default Button;
