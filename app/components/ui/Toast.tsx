/** Toast curto, não-bloqueante, auto-dismiss — aviso ao chegar numa tela (ex.: "N itens indisponíveis foram removidos" ao repetir pedido). */
import React, { useEffect } from 'react';
import { StyleProp, ViewStyle } from 'react-native';
import Animated, { FadeInDown, FadeOutDown } from 'react-native-reanimated';
import { colors, radius, shadows } from '@/theme';
import { Text } from './Text';

const DEFAULT_DURATION = 3000;

/** `message` nulo não renderiza nada. Some sozinho após `duration` ms. */
export function Toast({
  message,
  onHide,
  duration = DEFAULT_DURATION,
  style,
}: {
  message: string | null;
  onHide: () => void;
  duration?: number;
  style?: StyleProp<ViewStyle>;
}) {
  useEffect(() => {
    if (!message) return;
    const timer = setTimeout(onHide, duration);
    return () => clearTimeout(timer);
  }, [message, duration, onHide]);

  if (!message) return null;

  return (
    <Animated.View
      entering={FadeInDown}
      exiting={FadeOutDown}
      style={[
        {
          position: 'absolute',
          left: 16,
          right: 16,
          bottom: 24,
          backgroundColor: colors.surfaceInverse,
          borderRadius: radius.card,
          paddingVertical: 12,
          paddingHorizontal: 16,
        },
        shadows.pop,
        style,
      ]}
    >
      <Text size="sm" weight="semibold" color={colors.fgOnInverse}>
        {message}
      </Text>
    </Animated.View>
  );
}

export default Toast;
