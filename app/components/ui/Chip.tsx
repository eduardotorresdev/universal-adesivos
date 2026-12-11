/** Chip selecionável — portado de `.ua-chip` (ua.css). */
import React from 'react';
import { Pressable } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';

export function Chip({
  label,
  on = false,
  onPress,
}: {
  label: string;
  on?: boolean;
  onPress?: () => void;
}) {
  return (
    <Pressable
      onPress={onPress}
      style={{
        height: 32,
        paddingHorizontal: 14,
        borderRadius: 999,
        alignItems: 'center',
        justifyContent: 'center',
        backgroundColor: on ? 'transparent' : colors.surfaceMuted,
        borderWidth: 1.5,
        borderColor: on ? colors.primary : 'transparent',
      }}
    >
      <Text size="md" weight="medium" color={on ? colors.primary : colors.fg}>
        {label}
      </Text>
    </Pressable>
  );
}

export default Chip;
