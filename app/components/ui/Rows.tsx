/** Linhas de lista — ChannelRow (atendimento) e AcctRow/AcctSection (minha conta). */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors, radius, shadows } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';
import { IconName } from './icons';

/** Canal de atendimento (.channel-row). Separador desenhado por este componente. */
export function ChannelRow({
  icon,
  tileBg,
  tileColor = '#fff',
  label,
  value,
  badge,
  last,
  onPress,
}: {
  icon: IconName;
  tileBg: string;
  tileColor?: string;
  label: string;
  value: string;
  badge?: string;
  last?: boolean;
  onPress?: () => void;
}) {
  return (
    <Pressable
      onPress={onPress}
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 13,
        paddingVertical: 14,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <View
        style={{
          width: 42,
          height: 42,
          borderRadius: 12,
          backgroundColor: tileBg,
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <Icon name={icon} size={20} color={tileColor} />
      </View>
      <View style={{ flex: 1 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
          <Text size="base" weight="bold">
            {label}
          </Text>
          {badge ? (
            <View
              style={{
                paddingVertical: 2,
                paddingHorizontal: 6,
                borderRadius: 999,
                backgroundColor: colors.successSubtle,
              }}
            >
              <Text size={10} weight="extrabold" color={colors.successStrong}>
                {badge}
              </Text>
            </View>
          ) : null}
        </View>
        <Text size="md" color={colors.fgMuted} style={{ marginTop: 2 }}>
          {value}
        </Text>
      </View>
      <Icon name="chevRight" size={18} color={colors.fgSubtle} />
    </Pressable>
  );
}

/** Linha de dado da conta (label + valor + ação opcional). */
export function AcctRow({
  label,
  value,
  action,
  last,
  onAction,
}: {
  label: string;
  value: string;
  action?: string;
  last?: boolean;
  onAction?: () => void;
}) {
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        paddingVertical: 11,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <View style={{ flex: 1 }}>
        <Text size={11} weight="semibold" color={colors.fgMuted} style={{ textTransform: 'uppercase', letterSpacing: 0.3 }}>
          {label}
        </Text>
        <Text size="base" weight="semibold" style={{ marginTop: 2 }}>
          {value}
        </Text>
      </View>
      {action ? (
        <Pressable onPress={onAction} hitSlop={8}>
          <Text size="sm" weight="semibold" color={colors.primary}>
            {action}
          </Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/** Seção da conta: título + card com linhas (separadores borda a borda). */
export function AcctSection({
  title,
  children,
}: {
  title: string;
  children: React.ReactNode;
}) {
  return (
    <View style={{ gap: 8 }}>
      <Text size="xs" weight="semibold" color={colors.fgMuted} style={{ textTransform: 'uppercase', letterSpacing: 0.4, paddingHorizontal: 4 }}>
        {title}
      </Text>
      <View
        style={[
          { backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden' },
          shadows.card,
        ]}
      >
        {children}
      </View>
    </View>
  );
}
