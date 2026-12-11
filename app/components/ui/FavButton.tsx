/** Botão de favorito — portado de `.ua-fav-btn`.
 *  Ativar = pressionar e segurar: o coração cresce até 1.5x enquanto segurado
 *  (vibrando), e ao soltar encolhe suavemente de volta. Desativar = toque simples. */
import React, { useEffect, useRef, useState } from 'react';
import { Pressable, ViewStyle, StyleProp } from 'react-native';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withTiming,
  Easing,
  runOnJS,
} from 'react-native-reanimated';
import { colors, shadows } from '@/theme';
import { Icon } from './Icon';
import { Confetti } from './Confetti';
import { hapticLight } from './feedback';

export function FavButton({
  on = false,
  onToggle,
  style,
  size = 26,
}: {
  on?: boolean;
  onToggle?: () => void;
  style?: StyleProp<ViewStyle>;
  size?: number;
}) {
  const scale = useSharedValue(1);
  const fill = useSharedValue(on ? 1 : 0);
  const [confetti, setConfetti] = useState(0);
  const hapticTimer = useRef<ReturnType<typeof setInterval> | null>(null);

  useEffect(() => {
    fill.value = withTiming(on ? 1 : 0, { duration: 220 });
  }, [on, fill]);

  const stopHaptics = () => {
    if (hapticTimer.current) {
      clearInterval(hapticTimer.current);
      hapticTimer.current = null;
    }
  };

  // Para a vibração ao desmontar.
  useEffect(() => stopHaptics, []);

  const startHaptics = () => {
    if (hapticTimer.current) return;
    hapticLight();
    hapticTimer.current = setInterval(hapticLight, 80);
  };

  const handlePressIn = () => {
    if (on) return; // o efeito de crescer só acontece ao ATIVAR
    startHaptics();
    // cresce progressivamente até 1.5x enquanto segurado
    scale.value = withTiming(1.5, { duration: 700, easing: Easing.out(Easing.quad) });
  };

  const handlePressOut = () => {
    if (on) {
      onToggle?.(); // já estava favoritado → desativa (toque simples)
      return;
    }
    // soltou: encolhe suave de volta e ativa; vibra até o fim do encolhimento
    scale.value = withTiming(1, { duration: 280, easing: Easing.out(Easing.quad) }, (finished) => {
      if (finished) runOnJS(stopHaptics)();
    });
    setConfetti((c) => c + 1);
    onToggle?.();
  };

  const containerStyle = useAnimatedStyle(() => ({ transform: [{ scale: scale.value }] }));
  const filledStyle = useAnimatedStyle(() => ({
    opacity: fill.value,
    transform: [{ scale: 0.6 + fill.value * 0.4 }],
  }));

  const heart = size * 0.62;

  return (
    <Animated.View style={[{ position: 'absolute' }, style, containerStyle]}>
      <Confetti trigger={confetti} />
      <Pressable
        testID="fav-toggle"
        onPressIn={handlePressIn}
        onPressOut={handlePressOut}
        hitSlop={6}
        style={[
          {
            width: size,
            height: size,
            borderRadius: size / 2,
            backgroundColor: 'rgba(255,255,255,0.9)',
            alignItems: 'center',
            justifyContent: 'center',
          },
          shadows.card,
        ]}
      >
        {/* Coração vazio (base) */}
        <Icon name="heart" size={heart} stroke={2} color={colors.fgMuted} />
        {/* Coração preenchido (crossfade) */}
        <Animated.View style={[{ position: 'absolute' }, filledStyle]}>
          <Icon name="heart" size={heart} stroke={2} color={colors.primary} fill={colors.primary} />
        </Animated.View>
      </Pressable>
    </Animated.View>
  );
}

export default FavButton;
