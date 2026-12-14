/** Preço — portado de `Price` / `.ua-pc-price` (ui.jsx / ua.css). */
import React, { useRef } from 'react';
import { View } from 'react-native';
import Animated, { withTiming, Easing } from 'react-native-reanimated';
import { colors } from '@/theme';
import { Text } from './Text';
import { brl } from '@/mocks/products';
import { textosDaUnidade, type PrecoUnitario } from '@/lib/precoUnitario';

/** Selo de "leve mais, pague menos" (#156): só quando o pacote sai mais barato por unidade. */
export function EconomiaSelo({ pct, unidade = 'un' }: { pct: number; unidade?: 'un' | 'par' }) {
  return (
    <View style={{ alignSelf: 'flex-start', paddingVertical: 2, paddingHorizontal: 6, borderRadius: 6, backgroundColor: colors.successSubtle }}>
      <Text size={11} weight="extrabold" color={colors.successStrong}>
        -{pct}% {textosDaUnidade(unidade).por}
      </Text>
    </View>
  );
}

export function Price({
  value,
  prev,
  variant = 'horizontal',
  accent,
  size = 19,
  reserveStrike = false,
  unidade,
}: {
  value: number;
  prev?: number;
  variant?: 'horizontal' | 'vertical';
  accent?: boolean;
  size?: number;
  /** Reserva a linha do preço-riscado mesmo sem `prev` — mantém a altura estável
   *  entre pacotes com/sem desconto (só na variante `vertical`). */
  reserveStrike?: boolean;
  /** Pacote com mais de 1 unidade (#156): o unitário vira o destaque e o total do pacote vai embaixo. */
  unidade?: PrecoUnitario | null;
}) {
  const total = value;
  if (unidade) {
    value = unidade.unitario;
    prev = prev ? Math.round((prev / unidade.quantidade) * 100) / 100 : undefined;
  }
  const off = prev && prev > value ? Math.round((1 - value / prev) * 100) : 0;
  const nowColor = accent ? colors.primary : colors.fg;
  const vertical = variant === 'vertical';

  const prevEl = prev ? (
    <Text
      size={12}
      weight="medium"
      color={colors.fgSubtle}
      style={{ textDecorationLine: 'line-through', marginBottom: vertical ? 2 : 0 }}
    >
      R$ {brl(prev)}
    </Text>
  ) : vertical && reserveStrike ? (
    // placeholder invisível com glyphs reais (altura de linha garantida) — ancora o valor
    <Text size={12} weight="medium" style={{ opacity: 0, marginBottom: 2 }}>
      R$ 0,00
    </Text>
  ) : null;

  const row = (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
      <Text size={size} weight="extrabold" color={nowColor} tracking="tight">
        R$ {brl(value)}
        {unidade ? (
          <Text size={12} weight="semibold" color={colors.fgMuted}>
            {' '}{textosDaUnidade(unidade.unidade).cada}
          </Text>
        ) : null}
      </Text>
      {off > 0 ? (
        <View style={{ paddingVertical: 2, paddingHorizontal: 6, borderRadius: 6, backgroundColor: colors.successSubtle }}>
          <Text size={11} weight="extrabold" color={colors.successStrong} style={{ letterSpacing: 0.2 }}>
            -{off}%
          </Text>
        </View>
      ) : null}
    </View>
  );

  const pacote = unidade ? (
    <>
      <Text size={12} weight="medium" color={colors.fgMuted}>
        R$ {brl(total)} o pacote
      </Text>
      {unidade.economia ? <EconomiaSelo pct={unidade.economia.pct} unidade={unidade.unidade} /> : null}
    </>
  ) : null;

  if (vertical) {
    return (
      <View style={{ alignItems: 'flex-start', gap: unidade ? 2 : 0 }}>
        {prevEl}
        {row}
        {pacote}
      </View>
    );
  }

  return (
    <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 6 }}>
      {prevEl}
      {row}
    </View>
  );
}

/** Timing da casa — crossfade de 220ms com desaceleração (Stepper/FavButton). */
const DURATION = 220;
const EASE = Easing.out(Easing.cubic);
/** Deslocamento curto do slide direcional (px) — sutil, não a coluna inteira. */
const SLIDE = 24;

const TIMING = { duration: DURATION, easing: EASE } as const;

/** Preço com slide direcional sutil ao trocar de embalagem (`pkgIndex`).
 *  Sem estado nem escrita em shared value no render (à prova de loop). A camada
 *  animada é remontada por `pkgIndex`: o novo preço ENTRA deslizando do lado da
 *  direção (`entering` já aplica o estado inicial na UI thread — sem piscada) e o
 *  anterior SAI com fade (`exiting`). Um "sizer" invisível em fluxo fixa a altura
 *  estável; as camadas animadas ficam absolutas e sobrepostas. */
export function AnimatedPrice({
  value,
  prev,
  pkgIndex,
  accent,
  reserveStrike = false,
  unidade,
}: {
  value: number;
  prev?: number;
  pkgIndex: number;
  accent?: boolean;
  reserveStrike?: boolean;
  unidade?: PrecoUnitario | null;
}) {
  const prevIndexRef = useRef(pkgIndex);
  const dir = pkgIndex >= prevIndexRef.current ? 1 : -1; // +1 direita, -1 esquerda
  prevIndexRef.current = pkgIndex;
  const firstRef = useRef(true);
  const isFirst = firstRef.current;
  firstRef.current = false;

  // entra deslizando de dir*SLIDE → 0 com fade-in
  const entering = () => {
    'worklet';
    return {
      initialValues: { opacity: 0, transform: [{ translateX: dir * SLIDE }] },
      animations: {
        opacity: withTiming(1, TIMING),
        transform: [{ translateX: withTiming(0, TIMING) }],
      },
    };
  };
  // sai com fade no lugar (sem slide — direção não importa pro que está saindo)
  const exiting = () => {
    'worklet';
    return {
      initialValues: { opacity: 1 },
      animations: { opacity: withTiming(0, TIMING) },
    };
  };

  return (
    <View style={{ overflow: 'hidden', alignSelf: 'stretch' }}>
      {/* sizer invisível em fluxo: fixa a altura estável (não vira piscada/pulo) */}
      <View
        style={{ opacity: 0 }}
        pointerEvents="none"
        accessibilityElementsHidden
        importantForAccessibility="no-hide-descendants"
      >
        <Price value={value} prev={prev} variant="vertical" accent={accent} reserveStrike={reserveStrike} unidade={unidade} />
      </View>
      {/* camada animada sobreposta, remontada a cada troca de pkgIndex */}
      <Animated.View
        key={pkgIndex}
        entering={isFirst ? undefined : entering}
        exiting={exiting}
        style={{ position: 'absolute', left: 0, right: 0, top: 0 }}
      >
        <Price value={value} prev={prev} variant="vertical" accent={accent} reserveStrike={reserveStrike} unidade={unidade} />
      </Animated.View>
    </View>
  );
}

export default Price;
