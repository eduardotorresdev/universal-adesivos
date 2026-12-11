/** Tela de splash — portado de `.ua-splash` (ua.css). */
import React, { useEffect } from 'react';
import { Image, View } from 'react-native';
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

function Dot({ delay }: { delay: number }) {
  const p = useSharedValue(0);
  useEffect(() => {
    p.value = withDelay(
      delay,
      withRepeat(withTiming(1, { duration: 575, easing: Easing.inOut(Easing.ease) }), -1, true),
    );
  }, [p, delay]);
  const style = useAnimatedStyle(() => ({ opacity: interpolate(p.value, [0, 1], [0.28, 1]) }));
  return (
    <Animated.View
      style={[{ width: 7, height: 7, borderRadius: 4, backgroundColor: colors.primary }, style]}
    />
  );
}

export function Splash() {
  return (
    <View style={{ flex: 1, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' }}>
      <Image
        source={require('../../assets/logo.png')}
        style={{ width: 174, height: 60, resizeMode: 'contain' }}
      />
      <View style={{ flexDirection: 'row', gap: 7, marginTop: 24 }}>
        <Dot delay={0} />
        <Dot delay={160} />
        <Dot delay={320} />
      </View>
    </View>
  );
}

export default Splash;
