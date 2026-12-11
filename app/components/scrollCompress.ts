/**
 * Compressão guiada por scroll do header + barra de categorias do catálogo.
 *
 * Encapsula o shared value de scroll (e o handler que o alimenta na UI thread),
 * evitando manipular shared values soltos espalhados pela tela — mesmo padrão de
 * `heroTransition.ts`.
 *
 * - `useScrollCompress()` cria o controlador (usar uma vez, na tela que tem a
 *   lista scrollável + o Header/CategoryBar) e passa para ambos via prop `compress`.
 * - Cada componente lê `scrollY` **dentro de `useAnimatedStyle`** (nunca no render)
 *   e interpola os próprios paddings de `0` até `windowHeight * THRESHOLD_VH`.
 */
import { useMemo } from 'react';
import { useSharedValue, useAnimatedScrollHandler, SharedValue } from 'react-native-reanimated';

/** Fração da altura da viewport rolada até os paddings chegarem no piso. */
export const THRESHOLD_VH = 0.1;

/** Limiar do subheader (barra de categorias) — reage um pouco mais cedo. */
export const SUBHEADER_THRESHOLD_VH = 0.08;

export interface CompressController {
  /** offset vertical atual do scroll (alimentado pela UI thread). */
  scrollY: SharedValue<number>;
  /** handler a ligar no `onScroll` de um `Animated.FlatList`/`Animated.ScrollView`. */
  onScroll: ReturnType<typeof useAnimatedScrollHandler>;
}

export function useScrollCompress(): CompressController {
  const scrollY = useSharedValue(0);
  const onScroll = useAnimatedScrollHandler((e) => {
    scrollY.value = e.contentOffset.y;
  });
  // Estável: shared values e o handler não trocam de identidade entre renders.
  return useMemo(() => ({ scrollY, onScroll }), [scrollY, onScroll]);
}
