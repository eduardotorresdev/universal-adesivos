/** Check de sucesso com anéis pulsantes — portado de `.ua-success-check` (ua.css). */
import React, { useEffect } from 'react';
import { View } from 'react-native';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withRepeat,
  withTiming,
  withDelay,
  interpolate,
  Easing,
} from 'react-native-reanimated';
import { colors } from '@/theme';
import { Icon } from './Icon';

const SIZE = 66;

function Ring({ delay }: { delay: number }) {
  const p = useSharedValue(0);
  useEffect(() => {
    p.value = withDelay(
      delay,
      withRepeat(withTiming(1, { duration: 3800, easing: Easing.out(Easing.ease) }), -1, false),
    );
  }, [p, delay]);
  const style = useAnimatedStyle(() => ({
    transform: [{ scale: interpolate(p.value, [0, 1], [1, 2]) }],
    opacity: interpolate(p.value, [0, 1], [0.42, 0]),
  }));
  return (
    <Animated.View
      style={[
        {
          position: 'absolute',
          width: SIZE,
          height: SIZE,
          borderRadius: SIZE / 2,
          backgroundColor: colors.primary,
        },
        style,
      ]}
    />
  );
}

export function SuccessCheck() {
  return (
    <View
      style={{ width: SIZE, height: SIZE, alignItems: 'center', justifyContent: 'center', marginBottom: 24 }}
    >
      <Ring delay={0} />
      <Ring delay={1900} />
      <View
        style={{
          width: SIZE,
          height: SIZE,
          borderRadius: SIZE / 2,
          backgroundColor: colors.primary,
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <Icon name="check" size={32} stroke={2.6} color="#fff" />
      </View>
    </View>
  );
}

export default SuccessCheck;
