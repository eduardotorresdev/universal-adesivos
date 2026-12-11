/** Campo de entrada — portado de `.ua-input` (ua.css). */
import React, { useState } from 'react';
import { Pressable, View, TextInput, TextInputProps, ViewStyle, StyleProp } from 'react-native';
import { colors, radius, fontSize } from '@/theme';
import { Icon } from './Icon';
import { IconName } from './icons';

export type InputProps = TextInputProps & {
  icon?: IconName;
  containerStyle?: StyleProp<ViewStyle>;
  height?: number;
  /** Ação à direita dentro do campo (ex.: mostrar/ocultar senha). */
  right?: React.ReactNode;
};

export function Input({ icon, containerStyle, height = 48, right, style, ...rest }: InputProps) {
  const [focused, setFocused] = useState(false);
  // O destaque de foco é um overlay IRMÃO do container (opacity 0/1), nunca uma
  // mudança de estilo no ANCESTRAL do TextInput. Na New Architecture (Fabric),
  // alterar o estilo da View que contém o TextInput no foco fazia o campo perder o
  // first-responder (blur) a cada tecla — era impossível digitar. Mantendo o
  // ancestral com valores imutáveis e só trocando a opacidade de um irmão sobreposto,
  // o foco se mantém. (Identidade de array de estilo pode mudar a cada render — só o
  // valor no ancestral não pode mudar ao focar.)
  return (
    // `containerStyle` é layout no pai (ex.: flex: 1 numa linha) → vai no wrapper externo;
    // na View interna um flex: 1 sob pai em coluna sobrescrevia o `height` e achatava o campo.
    <View style={[{ borderRadius: radius.btn }, containerStyle]}>
      <View
        style={[
          {
            flexDirection: 'row',
            alignItems: 'center',
            gap: 10,
            height,
            paddingHorizontal: 14,
            borderRadius: radius.btn,
            backgroundColor: colors.surface,
            borderWidth: 1,
            borderColor: colors.border,
          },
        ]}
      >
        {icon ? <Icon name={icon} size={18} color={colors.fgMuted} /> : null}
        <TextInput
          {...rest}
          onFocus={(e) => {
            setFocused(true);
            rest.onFocus?.(e);
          }}
          onBlur={(e) => {
            setFocused(false);
            rest.onBlur?.(e);
          }}
          placeholderTextColor={colors.fgSubtle}
          style={[{ flex: 1, fontSize: fontSize.base, color: colors.fg, padding: 0, outlineWidth: 0 }, style]}
        />
        {right}
      </View>
      <View
        pointerEvents="none"
        style={{
          position: 'absolute',
          top: 0,
          left: 0,
          right: 0,
          bottom: 0,
          borderRadius: radius.btn,
          borderWidth: 1,
          borderColor: colors.primary,
          shadowColor: colors.primary,
          shadowOpacity: 0.18,
          shadowRadius: 4,
          shadowOffset: { width: 0, height: 0 },
          opacity: focused ? 1 : 0,
        }}
      />
    </View>
  );
}

export default Input;

/** Senha com cadeado e mostrar/ocultar — todo campo de senha do app usa este. */
export function PasswordInput(props: Omit<InputProps, 'secureTextEntry' | 'right'>) {
  const [visible, setVisible] = useState(false);
  return (
    <Input
      icon="lock"
      autoCapitalize="none"
      autoCorrect={false}
      {...props}
      secureTextEntry={!visible}
      right={
        <Pressable
          testID={props.testID ? `${props.testID}-toggle` : undefined}
          onPress={() => setVisible((v) => !v)}
          hitSlop={10}
          accessibilityRole="button"
          accessibilityLabel={visible ? 'Ocultar senha' : 'Mostrar senha'}
        >
          <Icon name={visible ? 'eyeOff' : 'eye'} size={18} color={colors.fgMuted} />
        </Pressable>
      }
    />
  );
}
