/** Campos compostos — FormField, SearchField, CouponField. */
import React, { useState } from 'react';
import { Pressable, View, TextInput, useWindowDimensions } from 'react-native';
import Animated, { useAnimatedStyle, interpolate, Extrapolation } from 'react-native-reanimated';
import { colors, radius, fontSize } from '@/theme';
import { CompressController, THRESHOLD_VH } from '@/components/scrollCompress';
import { brl } from '@/mocks/products';
import { Text } from './Text';
import { Icon } from './Icon';
import { Input } from './Input';

/** Label + Input (.ua-field). */
export function FormField({
  label,
  children,
}: {
  label: string;
  children: React.ReactNode;
}) {
  return (
    <View style={{ gap: 7 }}>
      <Text size="sm" weight="semibold" color={colors.fgMuted}>
        {label}
      </Text>
      {children}
    </View>
  );
}

/** Campo de busca com clear (.ua-search). */
export function SearchField({
  value,
  onChangeText,
  onClear,
  onFocus,
  onSubmitEditing,
  placeholder = 'Buscar produtos…',
  autoFocus,
  compress,
}: {
  value: string;
  onChangeText?: (t: string) => void;
  onClear?: () => void;
  onFocus?: () => void;
  onSubmitEditing?: () => void;
  placeholder?: string;
  autoFocus?: boolean;
  /** Mesma compressão do header: achata a altura (44 → 38) conforme o scroll.
      Sem ela, a altura fica cheia constante — idêntico ao estático. */
  compress?: CompressController;
}) {
  const [focused, setFocused] = useState(false);
  const { height: winH } = useWindowDimensions();
  // Espelha o achatamento do `SearchTrigger` (44 → 38) para que, ao virar campo
  // real, a caixa mantenha exatamente o tamanho atual — sem salto.
  const has = !!compress;
  const threshold = winH * THRESHOLD_VH;
  const flatStyle = useAnimatedStyle(() => ({
    height: has ? interpolate(compress!.scrollY.value, [0, threshold], [44, 38], Extrapolation.CLAMP) : 44,
  }));
  return (
    <Animated.View
      style={[{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 9,
        paddingHorizontal: 12,
        borderRadius: radius.btn,
        backgroundColor: colors.surface,
        // Borda fixa (não muda no foco → padding do input intacto). O destaque de
        // foco é um outline de 2px, que fica *por fora* da caixa e não desloca o
        // conteúdo — laranja mais escuro que o bg do header.
        borderWidth: 1,
        borderColor: colors.borderSubtle,
        outlineWidth: focused ? 2 : 0,
        outlineColor: colors.primaryStronger,
        outlineStyle: 'solid',
      }, flatStyle]}
    >
      <Icon name="search" size={18} color={colors.fgMuted} />
      <TextInput
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        placeholderTextColor={colors.fgSubtle}
        autoFocus={autoFocus}
        returnKeyType="search"
        onSubmitEditing={onSubmitEditing}
        onFocus={() => {
          setFocused(true);
          onFocus?.();
        }}
        onBlur={() => setFocused(false)}
        style={{ flex: 1, fontSize: fontSize.base, color: colors.fg, padding: 0, outlineWidth: 0 }}
      />
      {value.length > 0 ? (
        <Pressable onPress={onClear} hitSlop={8}>
          <Icon name="x" size={16} color={colors.fgSubtle} />
        </Pressable>
      ) : null}
    </Animated.View>
  );
}

/**
 * Campo de cupom (.ua-field especial). Estados: vazio / aplicado. O `discount` é
 * em **R$** (não %): o servidor abate um valor (`fixed` ou `percent` já convertido
 * — ver ADR 0010). `loading` trava o botão durante a mutação autoritativa; `error`
 * mostra a mensagem PT-BR do caso sob o campo.
 */
export function CouponField({
  applied,
  code,
  discount,
  onApply,
  onRemove,
  loading,
  error,
}: {
  applied?: boolean;
  code?: string;
  discount?: number;
  onApply?: (code: string) => void;
  onRemove?: () => void;
  loading?: boolean;
  error?: string | null;
}) {
  const [text, setText] = useState('');

  if (applied && code) {
    return (
      <View
        style={{
          flexDirection: 'row',
          alignItems: 'center',
          gap: 10,
          backgroundColor: colors.successSubtle,
          borderWidth: 1,
          borderColor: 'rgba(35,162,77,0.35)',
          borderRadius: radius.btn,
          paddingVertical: 11,
          paddingHorizontal: 13,
        }}
      >
        <Icon name="checkCircle" size={20} color={colors.success} />
        <Text size="md" weight="medium" color={colors.successStrong} style={{ flex: 1 }}>
          {code} aplicado{discount != null && discount > 0 ? ` · −R$ ${brl(discount)}` : ''}
        </Text>
        <Pressable onPress={onRemove} hitSlop={8} disabled={loading}>
          <Icon name="x" size={16} color={colors.successStrong} />
        </Pressable>
      </View>
    );
  }

  return (
    <View style={{ gap: 6 }}>
      <View style={{ flexDirection: 'row', gap: 8 }}>
        <Input
          placeholder="Inserir cupom"
          value={text}
          onChangeText={setText}
          autoCapitalize="characters"
          containerStyle={{ flex: 1 }}
        />
        <Pressable
          onPress={() => onApply?.(text)}
          disabled={loading || text.trim().length === 0}
          style={{
            paddingHorizontal: 18,
            justifyContent: 'center',
            borderRadius: radius.btn,
            backgroundColor: colors.secondary,
            opacity: loading || text.trim().length === 0 ? 0.6 : 1,
          }}
        >
          <Text size="base" weight="semibold" color="#fff">
            {loading ? 'Aplicando…' : 'Aplicar'}
          </Text>
        </Pressable>
      </View>
      {error ? (
        <Text size="sm" color={colors.danger}>
          {error}
        </Text>
      ) : null}
    </View>
  );
}
