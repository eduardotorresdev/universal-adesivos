/** Burst de confete (reanimated). Dispara quando `trigger` muda. */
import React, { useMemo } from 'react';
import { View } from 'react-native';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withTiming,
  withSequence,
  Easing,
  interpolate,
  type SharedValue,
} from 'react-native-reanimated';
import { colors } from '@/theme';

const PALETTE = [colors.primary, '#FFD23F', colors.success, colors.danger, colors.info];
const COUNT = 12;

function Particle({ index, run }: { index: number; run: SharedValue<number> }) {
  // Distribui as partículas radialmente (com leve variação determinística por índice).
  const angle = (Math.PI * 2 * index) / COUNT - Math.PI / 2;
  const dist = 26 + (index % 4) * 8;
  const dx = Math.cos(angle) * dist;
  const dy = Math.sin(angle) * dist - 10; // leve impulso pra cima
  const color = PALETTE[index % PALETTE.length];
  const size = 5 + (index % 3) * 2;

  const style = useAnimatedStyle(() => {
    const p = run.value;
    return {
      opacity: interpolate(p, [0, 0.15, 0.8, 1], [0, 1, 1, 0]),
      transform: [
        { translateX: interpolate(p, [0, 1], [0, dx]) },
        { translateY: interpolate(p, [0, 1], [0, dy + 18]) }, // gravidade no fim
        { scale: interpolate(p, [0, 0.2, 1], [0.2, 1, 0.6]) },
        { rotate: `${interpolate(p, [0, 1], [0, 180 + index * 12])}deg` },
      ],
    };
  });

  return (
    <Animated.View
      style={[
        { position: 'absolute', width: size, height: size, borderRadius: 1.5, backgroundColor: color },
        style,
      ]}
    />
  );
}

export function Confetti({ trigger }: { trigger: number }) {
  const run = useSharedValue(0);
  const particles = useMemo(() => Array.from({ length: COUNT }, (_, i) => i), []);

  // Reinicia a animação a cada novo trigger.
  React.useEffect(() => {
    if (trigger <= 0) return;
    run.value = 0;
    run.value = withSequence(withTiming(1, { duration: 800, easing: Easing.out(Easing.quad) }));
  }, [trigger, run]);

  if (trigger <= 0) return null;

  return (
    <View pointerEvents="none" style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, alignItems: 'center', justifyContent: 'center' }}>
      {particles.map((i) => (
        <Particle key={i} index={i} run={run} />
      ))}
    </View>
  );
}

export default Confetti;
