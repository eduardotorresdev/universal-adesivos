/** Dropdown de pacote + chips segmentados — de `ui.jsx` (.ua-pkgdd / .ua-chips). */
import React, { useEffect } from 'react';
import { Pressable, View } from 'react-native';
import Animated, { useSharedValue, useAnimatedStyle, withTiming, interpolateColor } from 'react-native-reanimated';
import { colors } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';

const DARK_BORDER = 'rgba(255,255,255,0.18)';
const DARK_TEXT = '#B7B7B7';

/** Trigger de dropdown (ex.: "Tipo de quantidade"). */
export function Select({
  label,
  onPress,
  fullWidth,
  dark,
}: {
  label: string;
  onPress?: () => void;
  fullWidth?: boolean;
  dark?: boolean;
}) {
  return (
    <Pressable
      onPress={onPress}
      style={{
        height: 32,
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'space-between',
        gap: 8,
        paddingHorizontal: 10,
        borderRadius: 9,
        borderWidth: 1.5,
        borderColor: dark ? DARK_BORDER : colors.border,
        backgroundColor: dark ? 'transparent' : colors.surface,
        width: fullWidth ? '100%' : undefined,
        alignSelf: fullWidth ? 'stretch' : 'flex-start',
      }}
    >
      <Text size="xs" weight="semibold" numberOfLines={1} color={dark ? DARK_TEXT : colors.fg} style={{ flexShrink: 1 }}>
        {label}
      </Text>
      <Icon name="chevDown" size={14} color={dark ? DARK_TEXT : colors.fgMuted} />
    </Pressable>
  );
}

/** Chips segmentados (2 opções) — seletor de embalagem horizontal. */
export function SegChips({
  options,
  active,
  onSelect,
  dark,
}: {
  options: string[];
  active: number;
  onSelect: (i: number) => void;
  dark?: boolean;
}) {
  return (
    <View style={{ flexDirection: 'row', gap: 6, width: '100%' }}>
      {options.map((opt, i) => (
        <SegChip key={opt + i} label={opt} on={i === active} dark={dark} onPress={() => onSelect(i)} />
      ))}
    </View>
  );
}

/** Chip individual com transição suave de cor (bg/borda). */
function SegChip({ label, on, dark, onPress }: { label: string; on: boolean; dark?: boolean; onPress: () => void }) {
  const t = useSharedValue(on ? 1 : 0);
  useEffect(() => {
    t.value = withTiming(on ? 1 : 0, { duration: 160 });
  }, [on, t]);

  const offBg = dark ? 'transparent' : colors.surface;
  const onBg = dark ? colors.primary : colors.primarySubtle;
  const offBorder = dark ? DARK_BORDER : colors.border;

  const animStyle = useAnimatedStyle(() => ({
    backgroundColor: interpolateColor(t.value, [0, 1], [offBg, onBg]),
    borderColor: interpolateColor(t.value, [0, 1], [offBorder, colors.primary]),
  }));

  const fg = on ? (dark ? '#111' : colors.primaryStrong) : dark ? DARK_TEXT : colors.fgMuted;

  return (
    <Pressable style={{ flex: 1, minWidth: 0 }} onPress={onPress}>
      <Animated.View
        style={[
          {
            height: 32,
            paddingHorizontal: 6,
            borderRadius: 9,
            alignItems: 'center',
            justifyContent: 'center',
            borderWidth: 1.5,
          },
          animStyle,
        ]}
      >
        <Text size="xs" weight="semibold" numberOfLines={1} color={fg}>
          {label}
        </Text>
      </Animated.View>
    </Pressable>
  );
}
