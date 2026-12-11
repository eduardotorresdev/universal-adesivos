/** Badges — portado de `.ua-badge-corner` / `.ua-lanc` / HighlightBadge (ui.jsx). */
import React, { useEffect, useState } from 'react';
import { View, ViewStyle, StyleProp } from 'react-native';
import Svg, { Defs, LinearGradient as SvgLinearGradient, Stop, Rect } from 'react-native-svg';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withRepeat,
  withSequence,
  withTiming,
  withDelay,
  interpolate,
  Easing,
} from 'react-native-reanimated';
import { colors } from '@/theme';
import { resolveHighlightTag } from '@/lib/highlightTag';
import { Text } from './Text';
import { Icon } from './Icon';

/** Badge de canto genérico (ex.: "-15%"). */
export function BadgeCorner({
  label,
  bg = colors.primary,
  color = colors.onPrimary,
  style,
}: {
  label: string;
  bg?: string;
  color?: string;
  style?: StyleProp<ViewStyle>;
}) {
  return (
    <View
      style={[
        { paddingVertical: 4, paddingHorizontal: 8, borderRadius: 999, backgroundColor: bg, alignSelf: 'flex-start' },
        style,
      ]}
    >
      <Text size={10} weight="extrabold" color={color} style={{ letterSpacing: 0.5, textTransform: 'uppercase' }}>
        {label}
      </Text>
    </View>
  );
}

/** Badge de promoção: ícone de porcentagem + "Promoção" (uppercase). */
export function PromoBadge({ style }: { style?: StyleProp<ViewStyle> }) {
  return (
    <View
      style={[
        {
          flexDirection: 'row',
          alignItems: 'center',
          gap: 4,
          paddingVertical: 4,
          paddingHorizontal: 8,
          borderRadius: 999,
          backgroundColor: colors.primary,
          alignSelf: 'flex-start',
        },
        style,
      ]}
    >
      <Icon name="percent" size={11} stroke={2.4} color="#fff" />
      <Text size={10} weight="extrabold" color="#fff" style={{ letterSpacing: 0.5, textTransform: 'uppercase' }}>
        Promoção
      </Text>
    </View>
  );
}

/** Badge "Exclusivo" — tratamento premium (âmbar/dourado), distinto de promo/lançamento.
 *  Só é renderizado para quem é elegível (o gating já filtrou no servidor — ADR 0015). */
export function ExclusivoBadge({ style }: { style?: StyleProp<ViewStyle> }) {
  return (
    <View
      style={[
        {
          flexDirection: 'row',
          alignItems: 'center',
          gap: 4,
          paddingVertical: 4,
          paddingHorizontal: 8,
          borderRadius: 999,
          // Strong (amber[700]): garante contraste do texto/ícone branco (6.79:1).
          // O `premium` (amber[600]) fica para a moldura decorativa do card.
          backgroundColor: colors.premiumStrong,
          alignSelf: 'flex-start',
        },
        style,
      ]}
    >
      <Icon name="sparkles" size={11} stroke={2.4} color="#fff" />
      <Text size={10} weight="extrabold" color={colors.onPremium} style={{ letterSpacing: 0.5, textTransform: 'uppercase' }}>
        Exclusivo
      </Text>
    </View>
  );
}

const BAND = 54;
const BAND_H = 64;

/** Shine diagonal animado (varredura esquerda→direita em loop, tipo skeleton). */
function Shine() {
  const [w, setW] = useState(0);
  const p = useSharedValue(0);

  useEffect(() => {
    // sweep contínuo (lento) com uma pausa entre os ciclos
    p.value = withRepeat(
      withSequence(
        withTiming(1, { duration: 1900, easing: Easing.inOut(Easing.ease) }),
        withDelay(900, withTiming(1, { duration: 0 })),
      ),
      -1,
      false,
    );
  }, [p]);

  const style = useAnimatedStyle(() => ({
    transform: [
      { translateX: interpolate(p.value, [0, 1], [-BAND, (w || 120) + BAND]) },
      { rotate: '18deg' },
    ],
  }));

  return (
    <View
      onLayout={(e) => setW(e.nativeEvent.layout.width)}
      pointerEvents="none"
      style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, overflow: 'hidden' }}
    >
      <Animated.View style={[{ position: 'absolute', top: -(BAND_H - 22) / 2, width: BAND, height: BAND_H }, style]}>
        <Svg width={BAND} height={BAND_H}>
          <Defs>
            <SvgLinearGradient id="lancShine" x1="0" y1="0" x2="1" y2="0">
              <Stop offset="0" stopColor="#FFEBAA" stopOpacity={0} />
              <Stop offset="0.5" stopColor="#FFEBAA" stopOpacity={0.55} />
              <Stop offset="1" stopColor="#FFEBAA" stopOpacity={0} />
            </SvgLinearGradient>
          </Defs>
          <Rect x="0" y="0" width={BAND} height={BAND_H} fill="url(#lancShine)" />
        </Svg>
      </Animated.View>
    </View>
  );
}

/** Badge "Lançamento" — fundo escuro, texto laranja, raio amarelo + shine diagonal. */
export function LancBadge({ style }: { style?: StyleProp<ViewStyle> }) {
  return (
    <View
      style={[
        {
          flexDirection: 'row',
          alignItems: 'center',
          gap: 4,
          paddingVertical: 4,
          paddingHorizontal: 8,
          borderRadius: 999,
          backgroundColor: colors.secondary,
          alignSelf: 'flex-start',
          overflow: 'hidden',
        },
        style,
      ]}
    >
      <Shine />
      <Icon name="zap" size={11} color="#FFD23F" fill="#FFD23F" />
      <Text size={10} weight="extrabold" color={colors.primary} style={{ letterSpacing: 0.5, textTransform: 'uppercase' }}>
        Lançamento
      </Text>
    </View>
  );
}

/** Badge de destaque do card: precedência Exclusivo > Promoção > Lançamento
 *  (ADR 0015, issue #123) — só uma tag aparece por vez, via `resolveHighlightTag`. */
export function HighlightBadge({
  exclusivo,
  promo,
  lanc,
  style,
}: {
  exclusivo?: boolean;
  promo?: boolean;
  lanc?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  const tag = resolveHighlightTag({ exclusivo, promo, lanc });
  if (tag === 'exclusivo') return <ExclusivoBadge style={style} />;
  if (tag === 'promo') return <PromoBadge style={style} />;
  if (tag === 'lanc') return <LancBadge style={style} />;
  return null;
}

export default BadgeCorner;
