/** Cabeçalho do app — portado de `.ua-header` (ui.jsx). */
import React from 'react';
import { Image, Pressable, View, useWindowDimensions } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { useAnimatedStyle, interpolate, Extrapolation } from 'react-native-reanimated';
import { colors } from '@/theme';
import { CompressController, THRESHOLD_VH } from '@/components/scrollCompress';
import { Text } from './Text';
import { Icon } from './Icon';
import { AccountCTA } from './AccountCTA';

export function Header({
  title,
  logo = false,
  variant = 'primary',
  onBack,
  account = 'in',
  onAvatar,
  onHelp,
  avatarRef,
  rightLabel,
  onRightLabel,
  showAccount = true,
  compress,
  children,
}: {
  title?: string;
  /** Mostra o logo à esquerda em vez do título central (header do catálogo). */
  logo?: boolean;
  variant?: 'primary' | 'scope';
  onBack?: () => void;
  account?: 'in' | 'out';
  onAvatar?: () => void;
  /** CTA de ajuda (atendimento) — ícone à direita do avatar/Entrar. */
  onHelp?: () => void;
  /** Ref ao avatar — âncora do AccountMenu (popover). */
  avatarRef?: React.Ref<View>;
  /** Link textual à direita (ex.: "Limpar" no carrinho). */
  rightLabel?: string;
  onRightLabel?: () => void;
  showAccount?: boolean;
  /** Quando presente, comprime os paddings verticais conforme o scroll. */
  compress?: CompressController;
  /** Conteúdo extra abaixo da barra (ex.: campo de busca). */
  children?: React.ReactNode;
}) {
  const insets = useSafeAreaInsets();
  const { height } = useWindowDimensions();
  const bg = variant === 'scope' ? colors.secondary : colors.primary;
  const titleColor = variant === 'scope' ? colors.primary : colors.onPrimary;

  // Sem `compress`, os estilos retornam os valores cheios constantes → layout
  // idêntico ao estático (mesma disciplina de `useHeroCardStyle`).
  const has = !!compress;
  const threshold = height * THRESHOLD_VH;
  const rootStyle = useAnimatedStyle(() => ({
    paddingTop: insets.top + (has ? interpolate(compress!.scrollY.value, [0, threshold], [4, 2], Extrapolation.CLAMP) : 4),
  }));
  // Gap logo↔busca (paddingTop) e respiro abaixo da busca (paddingBottom) reduzem
  // suave: só 25% do valor (piso em 75%).
  const childrenStyle = useAnimatedStyle(() => ({
    paddingTop: has ? interpolate(compress!.scrollY.value, [0, threshold], [2, 1.5], Extrapolation.CLAMP) : 2,
    paddingBottom: has ? interpolate(compress!.scrollY.value, [0, threshold], [12, 9], Extrapolation.CLAMP) : 12,
  }));

  return (
    <Animated.View style={[{ backgroundColor: bg }, rootStyle]}>
      <View
        style={{
          height: 50,
          flexDirection: 'row',
          alignItems: 'center',
          paddingHorizontal: 14,
        }}
      >
        {/* Título centralizado dentro de uma View com `pointerEvents="none"`: no
            Android o `Text` ignora `pointerEvents`, então o título absoluto solto
            engolia o toque da seta de voltar (#177). */}
        {!logo && title ? (
          <View
            pointerEvents="none"
            style={{ position: 'absolute', left: 54, right: 54, top: 0, bottom: 0, justifyContent: 'center' }}
          >
            <Text size="xl" weight="semibold" color={titleColor} numberOfLines={1} style={{ textAlign: 'center' }}>
              {title}
            </Text>
          </View>
        ) : null}
        {onBack ? (
          <Pressable
            testID="header-back"
            onPress={onBack}
            hitSlop={8}
            accessibilityRole="button"
            accessibilityLabel="Voltar"
            style={{ width: 40, height: 40, justifyContent: 'center' }}
          >
            <Icon name="back" size={24} color={variant === 'scope' ? '#fff' : colors.onPrimary} />
          </Pressable>
        ) : null}
        {logo ? (
          <Image
            source={require('../../assets/logo.png')}
            // Largura = altura × aspect real (476×135) p/ a caixa colar no desenho e
            // não sobrar slack lateral do `contain` — borda esquerda alinha com a busca.
            style={{ height: 30, width: 30 * (476 / 135), resizeMode: 'contain' }}
          />
        ) : null}
        <View style={{ flex: 1 }} />
        {rightLabel ? (
          <Pressable onPress={onRightLabel} hitSlop={8}>
            <Text size="base" weight="semibold" color={variant === 'scope' ? colors.primary : colors.onPrimary}>
              {rightLabel}
            </Text>
          </Pressable>
        ) : showAccount ? (
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <AccountCTA
              ref={avatarRef}
              state={account}
              onDark={variant === 'scope'}
              onPress={onAvatar}
              compact={!logo && !!title}
            />
            {onHelp ? <HelpCTA onDark={variant === 'scope'} onPress={onHelp} /> : null}
          </View>
        ) : null}
      </View>
      {children ? <Animated.View style={[{ paddingHorizontal: 12 }, childrenStyle]}>{children}</Animated.View> : null}
    </Animated.View>
  );
}

/** CTA de ajuda (atendimento) — botão circular icon-only ao lado do avatar/Entrar. */
function HelpCTA({ onDark, onPress }: { onDark?: boolean; onPress?: () => void }) {
  return (
    <Pressable
      testID="header-help"
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel="Atendimento"
      hitSlop={8}
      style={{
        width: 36,
        height: 36,
        borderRadius: 18,
        // Laranja mais escuro que o header (primary) p/ destacar com ícone branco.
        backgroundColor: onDark ? 'rgba(255,255,255,0.22)' : colors.primaryStronger,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Icon name="headphones" size={18} color="#fff" />
    </Pressable>
  );
}

export default Header;
