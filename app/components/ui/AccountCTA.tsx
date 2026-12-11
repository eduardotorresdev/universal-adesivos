/** CTA de conta — portado de `AccountCTA` (ui.jsx). Dois estados: in/out. */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors, shadows } from '@/theme';
import { Text } from './Text';
import { UserSolid } from './Logos';

export const AccountCTA = React.forwardRef<View, {
  state?: 'in' | 'out';
  onDark?: boolean;
  onPress?: () => void;
  testID?: string;
  /** Visitante sem a pílula "Entrar": botão redondo do tamanho do avatar — usado
   *  quando o header tem título centralizado, que a pílula larga cobriria. */
  compact?: boolean;
}>(function AccountCTA({ state = 'in', onDark = false, onPress, testID = 'account-cta', compact = false }, ref) {
  if (state === 'out' && !compact) {
    // Pílula "Entrar"
    return (
      <Pressable
        ref={ref}
        testID={testID}
        onPress={onPress}
        style={[
          {
            flexDirection: 'row',
            alignItems: 'center',
            gap: 6,
            height: 36,
            paddingLeft: 4,
            paddingRight: 14,
            borderRadius: 999,
            backgroundColor: onDark ? colors.primary : '#fff',
          },
          shadows.card,
        ]}
      >
        <View
          style={{
            width: 28,
            height: 28,
            borderRadius: 14,
            backgroundColor: onDark ? 'rgba(255,255,255,0.22)' : colors.primary,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <UserSolid size={15} color="#fff" />
        </View>
        <Text size="md" weight="bold" color={onDark ? '#fff' : colors.primaryStrong}>
          Entrar
        </Text>
      </Pressable>
    );
  }

  // Avatar sólido (logado)
  return (
    <Pressable
      ref={ref}
      testID={testID}
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel={state === 'out' ? 'Entrar' : 'Menu da conta'}
      style={[
        {
          width: 36,
          height: 36,
          borderRadius: 18,
          backgroundColor: onDark ? colors.primary : colors.primaryStrong,
          alignItems: 'center',
          justifyContent: 'center',
        },
        onDark ? shadows.card : null,
      ]}
    >
      <UserSolid size={18} color="#fff" />
    </Pressable>
  );
});

export default AccountCTA;
