/** Botão social (Google) — portado de `.ua-social` (ui.jsx). */
import React from 'react';
import { Pressable } from 'react-native';
import { colors, radius } from '@/theme';
import { Text } from './Text';
import { GoogleLogo } from './Logos';

export function SocialButton({
  provider,
  label,
  onPress,
  disabled,
  testID,
}: {
  provider: 'google';
  label: string;
  onPress?: () => void;
  disabled?: boolean;
  testID?: string;
}) {
  return (
    <Pressable
      testID={testID}
      onPress={onPress}
      disabled={disabled}
      accessibilityRole="button"
      accessibilityState={{ disabled }}
      style={({ pressed }) => ({
        height: 48,
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'center',
        gap: 10,
        borderRadius: radius.btn,
        borderWidth: 1,
        borderColor: colors.border,
        backgroundColor: colors.surface,
        opacity: disabled ? 0.6 : pressed ? 0.9 : 1,
      })}
    >
      {provider === 'google' ? <GoogleLogo size={18} /> : null}
      <Text size="base" weight="semibold">
        {label}
      </Text>
    </Pressable>
  );
}

export default SocialButton;
