/** Barra de categorias (scope bar) — portado de `CategoryBar` / `.ua-scopebar`. */
import React from 'react';
import { Platform, Pressable, ScrollView, StyleSheet, useWindowDimensions } from 'react-native';
import Animated, {
  useAnimatedStyle,
  useAnimatedProps,
  interpolate,
  interpolateColor,
  Extrapolation,
} from 'react-native-reanimated';
import { BlurView } from 'expo-blur';
import { colors } from '@/theme';
import { CompressController, SUBHEADER_THRESHOLD_VH } from '@/components/scrollCompress';
import { Text } from './Text';

const AnimatedBlurView = Animated.createAnimatedComponent(BlurView);

export function CategoryBar({
  items,
  active,
  onSelect,
  compress,
}: {
  items: string[];
  active: string;
  onSelect?: (item: string) => void;
  /** Quando presente, comprime a altura (respiro vertical) conforme o scroll. */
  compress?: CompressController;
}) {
  const { height } = useWindowDimensions();
  // Sem `compress`, tudo fica no estado de repouso (altura cheia, bg opaco, sem blur)
  // → idêntico ao estático.
  const has = !!compress;
  const threshold = height * SUBHEADER_THRESHOLD_VH;
  const barStyle = useAnimatedStyle(() => ({
    height: has ? interpolate(compress!.scrollY.value, [0, threshold], [48, 40], Extrapolation.CLAMP) : 48,
  }));
  // No fim da compressão o bg vira 85% opaco, revelando a lista borrada atrás.
  const bgStyle = useAnimatedStyle(() => ({
    backgroundColor: has
      ? interpolateColor(compress!.scrollY.value, [0, threshold], ['rgb(28,28,30)', 'rgba(28,28,30,0.85)'])
      : colors.secondary,
  }));
  const blurProps = useAnimatedProps(() => ({
    intensity: has ? interpolate(compress!.scrollY.value, [0, threshold], [0, 24], Extrapolation.CLAMP) : 0,
  }));

  return (
    <Animated.View style={[{ overflow: 'hidden' }, barStyle]}>
      {/* Android: o BlurView (dimezis) derruba o app ao rolar o catálogo
          ("Underflow in restore" em PreDrawBlurController.updateBlur); lá fica só a camada de cor. */}
      {has && Platform.OS === 'ios' ? (
        <AnimatedBlurView
          tint="dark"
          experimentalBlurMethod="dimezisBlurView"
          animatedProps={blurProps}
          style={StyleSheet.absoluteFill}
          pointerEvents="none"
        />
      ) : null}
      {/* Camada de cor sobre o blur: opaca em repouso (esconde o blur), 60% no fim. */}
      <Animated.View style={[StyleSheet.absoluteFill, bgStyle]} pointerEvents="none" />
      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={{ alignItems: 'center', gap: 8, paddingHorizontal: 14 }}
        style={{ flex: 1 }}
      >
        {items.map((item) => {
          const on = item === active;
          return (
            <Pressable
              key={item}
              onPress={() => onSelect?.(item)}
              style={{
                height: 32,
                paddingHorizontal: 14,
                borderRadius: 999,
                alignItems: 'center',
                justifyContent: 'center',
                backgroundColor: on ? colors.primary : 'transparent',
              }}
            >
              <Text
                size="md"
                weight={on ? 'semibold' : 'medium'}
                color={on ? '#fff' : 'rgba(255,255,255,0.72)'}
              >
                {item}
              </Text>
            </Pressable>
          );
        })}
      </ScrollView>
    </Animated.View>
  );
}

export default CategoryBar;
