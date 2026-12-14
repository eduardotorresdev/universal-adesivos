/** Steppers de quantidade — portado de `Stepper`/`CartStepper`/`AddToCart` (ui.jsx). */
import React, { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withTiming,
  interpolate,
  interpolateColor,
  runOnJS,
} from 'react-native-reanimated';
import { colors, radius, textStyle } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';
import { hapticLight, hapticSuccess, confirmRemoveFromCart } from './feedback';

/** Stepper padrão (− valor +). `editable` deixa digitar a quantidade (atacado);
 *  `label` nomeia os botões para leitor de tela ("Aumentar KS / Azul"). */
export function Stepper({
  value,
  onChange,
  size = 'md',
  editable = false,
  label,
  max = 9999,
}: {
  value: number;
  onChange: (v: number) => void;
  size?: 'md' | 'lg';
  editable?: boolean;
  label?: string;
  max?: number;
}) {
  const lg = size === 'lg';
  const dim = lg ? 38 : 28;
  // Área de toque de ~48dp mesmo com o botão visual menor.
  const slop = Math.max(0, Math.round((48 - dim) / 2));
  const btn = (icon: 'minus' | 'plus', delta: number) => (
    <Pressable
      onPress={() => onChange(Math.min(max, Math.max(0, value + delta)))}
      hitSlop={slop}
      accessibilityRole="button"
      accessibilityLabel={label ? `${delta > 0 ? 'Aumentar' : 'Diminuir'} ${label}` : delta > 0 ? 'Aumentar' : 'Diminuir'}
      style={{
        width: dim,
        height: dim,
        borderRadius: lg ? 10 : 8,
        borderWidth: 1.5,
        borderColor: '#CCCCCC',
        backgroundColor: colors.surface,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Icon name={icon} size={lg ? 20 : 16} color={colors.fg} />
    </Pressable>
  );
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: editable ? 10 : 14 }}>
      {btn('minus', -1)}
      {editable ? (
        <TextInput
          value={String(value)}
          onChangeText={(t) => onChange(Math.min(max, Number(t.replace(/\D/g, '')) || 0))}
          keyboardType="number-pad"
          inputMode="numeric"
          selectTextOnFocus
          maxLength={String(max).length}
          accessibilityLabel={label ? `Quantidade de ${label}` : 'Quantidade'}
          style={[
            textStyle({ size: lg ? 20 : 17, weight: 'semibold', color: colors.fg }),
            {
              width: 52,
              height: Math.max(dim, 36),
              paddingVertical: 0,
              paddingHorizontal: 4,
              textAlign: 'center',
              borderRadius: 8,
              borderWidth: 1.5,
              borderColor: value > 0 ? colors.primary : '#CCCCCC',
              backgroundColor: colors.surface,
            },
          ]}
        />
      ) : (
        <Text size={lg ? 20 : 17} weight="semibold" style={{ minWidth: 28, textAlign: 'center' }}>
          {value}
        </Text>
      )}
      {btn('plus', +1)}
    </View>
  );
}

/** Stepper compacto em pílula (carrinho). Em qty=1 o "−" vira lixeira. */
export function CartStepper({
  value,
  onChange,
  testID,
}: {
  value: number;
  onChange: (v: number) => void;
  testID?: string;
}) {
  const handleDec = () => {
    if (value <= 1) {
      confirmRemoveFromCart(() => onChange(0));
    } else {
      hapticLight();
      onChange(value - 1);
    }
  };
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 2,
        backgroundColor: '#F2F2F2',
        borderRadius: 11,
        padding: 3,
      }}
    >
      <Pressable
        testID={testID ? `${testID}-dec` : undefined}
        onPress={handleDec}
        style={{ width: 28, height: 28, borderRadius: 8, alignItems: 'center', justifyContent: 'center' }}
      >
        <Icon
          name={value <= 1 ? 'trash' : 'minus'}
          size={16}
          color={value <= 1 ? colors.danger : colors.primary}
        />
      </Pressable>
      <Text testID={testID ? `${testID}-value` : undefined} size="md" weight="bold" style={{ minWidth: 20, textAlign: 'center' }}>
        {value}
      </Text>
      <Pressable
        testID={testID ? `${testID}-inc` : undefined}
        onPress={() => onChange(value + 1)}
        style={{ width: 28, height: 28, borderRadius: 8, alignItems: 'center', justifyContent: 'center' }}
      >
        <Icon name="plus" size={16} color={colors.primary} />
      </Pressable>
    </View>
  );
}

type Phase = 'idle' | 'confirming' | 'exiting' | 'counter';

/** Adicionar ao carrinho — vira counter quando qty>0.
 *  Ao tocar "Adicionar": label vira "Adicionado", fundo/ícone/label fazem crossfade
 *  (claro: laranja→preto + laranja; lançamento: mantém laranja + branco) e, após 1.25s,
 *  a camada "Adicionado" faz fade-out revelando o counter por baixo.
 *  Counter: botões laterais laranja (ícones brancos) + miolo branco com número escuro.
 *  Variante `dark` (cards de lançamento): botões #3E3E47/laranja, miolo #2B2B2F/branco. */
export function AddToCart({
  value,
  onChange,
  height = 44,
  dark,
  total,
}: {
  value: number;
  onChange: (v: number) => void;
  height?: number;
  dark?: boolean;
  /** Pacote: o total da embalagem numa 2ª linha ("Adicionar" / "R$ 229,00"), que cabe no card estreito sem cortar. */
  total?: string;
}) {
  const [phase, setPhase] = useState<Phase>(value > 0 ? 'counter' : 'idle');
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const confirm = useSharedValue(0);
  const fade = useSharedValue(1); // opacidade da camada "Adicionado" ao sair

  const handleAdd = () => {
    hapticSuccess();
    onChange(1); // síncrono — preserva o contrato do botão
    setPhase('confirming');
  };

  // confirming → exiting após 1.25s
  useEffect(() => {
    if (phase !== 'confirming') return;
    timerRef.current = setTimeout(() => setPhase('exiting'), 1250);
    return () => {
      if (timerRef.current) clearTimeout(timerRef.current);
    };
  }, [phase]);

  // exiting: fade-out da camada "Adicionado" → commita no counter ao fim
  useEffect(() => {
    if (phase !== 'exiting') return;
    fade.value = 1;
    fade.value = withTiming(0, { duration: 240 }, (finished) => {
      if (finished) runOnJS(setPhase)('counter');
    });
  }, [phase, fade]);

  // reconciliação com `value` controlado (remoção externa / add externo)
  useEffect(() => {
    if (value <= 0 && phase !== 'idle') setPhase('idle');
    else if (value > 0 && phase === 'idle') setPhase('counter'); // add externo pula a confirmação
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value]);

  useEffect(() => {
    // mantém "Adicionado" visível também durante o fade-out (exiting)
    const on = phase === 'confirming' || phase === 'exiting';
    confirm.value = withTiming(on ? 1 : 0, { duration: 220 });
  }, [phase, confirm]);

  // fundo: claro = laranja→preto; escuro (lançamento) = laranja→laranja (sem mudança de bg)
  const confirmBg = dark ? colors.primary : colors.surfaceInverse;
  const confirmFg = dark ? colors.onPrimary : colors.primary;

  const bgStyle = useAnimatedStyle(() => ({
    backgroundColor: interpolateColor(confirm.value, [0, 1], [colors.primary, confirmBg]),
  }));
  const addLabelStyle = useAnimatedStyle(() => ({ opacity: interpolate(confirm.value, [0, 1], [1, 0]) }));
  const doneLabelStyle = useAnimatedStyle(() => ({ opacity: interpolate(confirm.value, [0, 0.5, 1], [0, 0, 1]) }));
  const cartStyle = useAnimatedStyle(() => ({ opacity: interpolate(confirm.value, [0, 1], [1, 0]) }));
  const checkStyle = useAnimatedStyle(() => ({ opacity: interpolate(confirm.value, [0, 1], [0, 1]) }));
  const fadeStyle = useAnimatedStyle(() => ({ opacity: fade.value }));

  const renderCounter = () => {
    const btnBg = dark ? '#3E3E47' : colors.primary;
    const btnIcon = dark ? colors.primary : colors.onPrimary;
    const midBg = dark ? colors.surfaceInverseMuted : colors.surfaceSunken;
    const midFg = dark ? '#fff' : colors.fg;

    const handleDec = () => {
      if (value <= 1) {
        confirmRemoveFromCart(() => onChange(0));
      } else {
        hapticLight();
        onChange(value - 1);
      }
    };

    return (
      <Animated.View
        style={{
          height,
          flexDirection: 'row',
          alignItems: 'center',
          borderRadius: radius.btn,
          overflow: 'hidden',
          backgroundColor: dark ? 'transparent' : colors.primary,
        }}
      >
        <Pressable
          onPress={handleDec}
          style={{ width: 44, height: '100%', alignItems: 'center', justifyContent: 'center', backgroundColor: btnBg }}
        >
          <Icon name={value <= 1 ? 'trash' : 'minus'} size={18} color={btnIcon} />
        </Pressable>
        <View style={{ flex: 1, height: '100%', alignItems: 'center', justifyContent: 'center', backgroundColor: midBg }}>
          <Text size="lg" weight="extrabold" color={midFg}>
            {value}
          </Text>
        </View>
        <Pressable
          onPress={() => onChange(value + 1)}
          style={{ width: 44, height: '100%', alignItems: 'center', justifyContent: 'center', backgroundColor: btnBg }}
        >
          <Icon name="plus" size={18} color={btnIcon} />
        </Pressable>
      </Animated.View>
    );
  };

  // idle | confirming | exiting — mesmo DOM, anima in-place
  const renderButton = () => (
    <Animated.View style={[{ height, borderRadius: radius.btn, overflow: 'hidden' }, bgStyle]}>
      <Pressable
        onPress={handleAdd}
        disabled={phase !== 'idle'}
        accessibilityLabel={total && phase === 'idle' ? `Adicionar, ${total}` : undefined}
        style={{ height: '100%', width: '100%', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 }}
      >
        {/* Ícone: cart → check */}
        <View style={{ width: 16, height: 16 }}>
          <Animated.View style={[StyleSheet.absoluteFill, cartStyle]}>
            <Icon name="cart" size={16} color={colors.onPrimary} />
          </Animated.View>
          <Animated.View style={[StyleSheet.absoluteFill, checkStyle]}>
            <Icon name="check" size={16} color={confirmFg} />
          </Animated.View>
        </View>
        {/* Label: Adicionar → Adicionado. Um sizer invisível em fluxo (com a palavra
            atualmente visível) dá largura à caixa; as duas labels ficam absolutas por
            cima e centradas. Assim a caixa "abraça" o texto visível (sem o fantasma de
            "Adicionado" alargando) e o conjunto ícone+label continua centrado — usa a
            entrelinha natural, então centraliza igual em qualquer altura de botão. */}
        <View style={{ alignItems: 'center', justifyContent: 'center' }}>
          <View style={{ alignItems: 'center', justifyContent: 'center' }}>
            {/* `aria-hidden`: o sizer é puramente geométrico. Sem isso o leitor de
                tela anuncia o rótulo duas vezes. */}
            <Text aria-hidden size="base" weight="semibold" numberOfLines={1} style={{ opacity: 0 }}>
              {phase === 'idle' ? 'Adicionar' : 'Adicionado'}
            </Text>
            <Animated.View style={[StyleSheet.absoluteFill, { alignItems: 'center', justifyContent: 'center' }, addLabelStyle]}>
              <Text size="base" weight="semibold" color={colors.onPrimary} numberOfLines={1}>
                Adicionar
              </Text>
            </Animated.View>
          </View>
          {total ? (
            <Animated.View style={addLabelStyle}>
              <Text testID="add-to-cart-total" size="xs" weight="bold" color={colors.onPrimary} numberOfLines={1}>
                {total}
              </Text>
            </Animated.View>
          ) : null}
          {/* "Adicionado" centrado nas 2 linhas quando há o total. */}
          <Animated.View style={[StyleSheet.absoluteFill, { alignItems: 'center', justifyContent: 'center' }, doneLabelStyle]}>
            <Text size="base" weight="semibold" color={confirmFg} numberOfLines={1}>
              Adicionado
            </Text>
          </Animated.View>
        </View>
      </Pressable>
    </Animated.View>
  );

  if (phase === 'counter') return renderCounter();

  // exiting: counter por baixo + camada "Adicionado" fazendo fade-out por cima
  if (phase === 'exiting') {
    return (
      <View>
        {renderCounter()}
        <Animated.View style={[StyleSheet.absoluteFill, fadeStyle]}>{renderButton()}</Animated.View>
      </View>
    );
  }

  return renderButton();
}
