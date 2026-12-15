/** Controles de filtro — FilterChip, CheckRow, ActionPill (de ui.jsx/filters.jsx). */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors, radius } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';
import { IconName } from './icons';

/** Chip de filtro com ícone e check quando ativo (.ua-fchip). */
export function FilterChip({
  label,
  icon,
  on = false,
  count,
  disabled = false,
  onPress,
}: {
  label: string;
  icon?: IconName;
  on?: boolean;
  /** Contagem do preview exibida ao lado do rótulo. */
  count?: number;
  /** Opção sem resultados: esmaecida e não-pressionável. */
  disabled?: boolean;
  onPress?: () => void;
}) {
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled && !on}
      accessibilityRole="button"
      accessibilityState={{ selected: on, disabled: disabled && !on }}
      // Alvo de 44 px também no web (#93), onde hitSlop não vale: a moldura transparente
      // soma 3 px em cima e embaixo, e a margem negativa devolve o layout de 38 px.
      style={{ paddingVertical: 3, marginVertical: -3 }}
    >
      <View
        style={{
          height: 38,
          flexDirection: 'row',
          alignItems: 'center',
          gap: 7,
          paddingHorizontal: 15,
          borderRadius: 999,
          borderWidth: 1.5,
          borderColor: on ? colors.primary : colors.border,
          backgroundColor: on ? colors.primarySubtle : colors.surface,
          opacity: disabled && !on ? 0.4 : 1,
        }}
      >
        {on ? (
          <Icon name="check" size={15} color={colors.primaryStrong} />
        ) : icon ? (
          <Icon name={icon} size={15} color={colors.fg} />
        ) : null}
        <Text size="md" weight="semibold" color={on ? colors.primaryStrong : colors.fg}>
          {label}
        </Text>
        {count != null ? (
          <Text size="xs" color={on ? colors.primaryStrong : colors.fgSubtle}>
            {count}
          </Text>
        ) : null}
      </View>
    </Pressable>
  );
}

/** Linha de checkbox com contagem (.ua-crow). Separador desenhado pelo pai. */
export function CheckRow({
  name,
  count,
  on = false,
  disabled = false,
  onPress,
}: {
  name: string;
  count?: number;
  on?: boolean;
  /** Opção sem resultados: esmaecida e não-pressionável. */
  disabled?: boolean;
  onPress?: () => void;
}) {
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled && !on}
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        minHeight: 44,
        paddingHorizontal: 14,
        opacity: disabled && !on ? 0.4 : 1,
      }}
    >
      <View
        style={{
          width: 22,
          height: 22,
          borderRadius: 6,
          borderWidth: 1.8,
          borderColor: on ? colors.primary : colors.borderStrong,
          backgroundColor: on ? colors.primary : 'transparent',
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        {on ? <Icon name="check" size={14} stroke={3} color="#fff" /> : null}
      </View>
      <Text size="base" style={{ flex: 1 }}>
        {name}
      </Text>
      {count != null ? (
        <Text size="xs" color={colors.fgSubtle}>
          {count}
        </Text>
      ) : null}
    </Pressable>
  );
}

/** Amostra de cor (render_type=color_swatch) — círculo com anel quando ativo. */
export function ColorSwatch({
  hex,
  label,
  on = false,
  disabled = false,
  onPress,
}: {
  hex: string;
  label: string;
  on?: boolean;
  disabled?: boolean;
  onPress?: () => void;
}) {
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled && !on}
      style={{ alignItems: 'center', gap: 5, width: 56, opacity: disabled && !on ? 0.4 : 1 }}
    >
      <View
        style={{
          width: 36,
          height: 36,
          borderRadius: 999,
          backgroundColor: hex,
          borderWidth: on ? 2 : 1,
          borderColor: on ? colors.primary : colors.border,
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        {on ? <Icon name="check" size={16} stroke={3} color="#fff" /> : null}
      </View>
      <Text size="xs" color={on ? colors.primaryStrong : colors.fgSubtle} numberOfLines={1}>
        {label}
      </Text>
    </Pressable>
  );
}

/** Pílula de ação (ordenar/filtrar) com badge opcional (.ua-pill-btn). */
export const ActionPill = React.forwardRef<View, {
  label: string;
  icon?: IconName;
  on?: boolean;
  count?: number;
  /** Pílula pequena (o Filtros, menor que o Ordenar, como no site). */
  small?: boolean;
  onPress?: () => void;
}>(function ActionPill({ label, icon, on = false, count, small = false, onPress }, ref) {
  return (
    <Pressable
      ref={ref}
      onPress={onPress}
      accessibilityRole="button"
      hitSlop={small ? 6 : undefined}
      style={{
        height: small ? 28 : 34,
        flexDirection: 'row',
        alignItems: 'center',
        gap: small ? 5 : 7,
        paddingHorizontal: small ? 10 : 12,
        borderRadius: small ? 999 : radius.btn,
        borderWidth: 1,
        borderColor: on ? colors.primary : colors.border,
        backgroundColor: on ? colors.primarySubtle : colors.surface,
      }}
    >
      {icon ? <Icon name={icon} size={small ? 14 : 16} color={on ? colors.primary : colors.fg} /> : null}
      <Text size={small ? 'sm' : 'md'} weight={small ? 'semibold' : 'medium'} color={on ? colors.primary : colors.fg}>
        {label}
      </Text>
      {count != null && count > 0 ? (
        <View
          style={{
            minWidth: 18,
            height: 18,
            paddingHorizontal: 4,
            borderRadius: 9,
            backgroundColor: colors.primary,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <Text size={11.5} weight="extrabold" color="#fff">
            {count}
          </Text>
        </View>
      ) : null}
    </Pressable>
  );
});
