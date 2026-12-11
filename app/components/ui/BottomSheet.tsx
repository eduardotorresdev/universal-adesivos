/** Bottom sheet (scrim + slide up) — portado de `.ua-sheet` (ua.css). */
import React, { useCallback, useEffect, useState } from 'react';
import { Modal, Pressable, View } from 'react-native';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withTiming,
  runOnJS,
  Easing,
} from 'react-native-reanimated';
import { KeyboardAvoidingView } from 'react-native-keyboard-controller';
import { useFooterInset } from '@/lib/keyboard';
import { colors, radius, shadows } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';

export function BottomSheet({
  visible,
  title,
  onClose,
  children,
  footer,
}: {
  visible: boolean;
  title?: string;
  onClose?: () => void;
  children?: React.ReactNode;
  footer?: React.ReactNode;
}) {
  const footerInset = useFooterInset();
  // Mantém a árvore montada durante a animação de fechamento (à la Popover):
  // o Modal desmontaria no mesmo frame em que `visible` vira false, cortando
  // o slide reverso. Aqui só desmonta ao fim do close.
  const [mounted, setMounted] = useState(visible);
  const progress = useSharedValue(0); // 0 = fechado, 1 = aberto
  // Altura medida do sheet (fallback antes do 1º layout) p/ o slide de saída
  // descer exatamente a própria altura.
  const sheetH = useSharedValue(0);

  // Abertura: monta e desliza p/ cima + fade do scrim.
  useEffect(() => {
    if (visible) {
      setMounted(true);
      progress.value = withTiming(1, { duration: 300, easing: Easing.out(Easing.cubic) });
    }
  }, [visible]); // eslint-disable-line react-hooks/exhaustive-deps

  const finishClose = useCallback(() => setMounted(false), []);

  // Fechamento: roda o slide/fade reverso e só então desmonta.
  useEffect(() => {
    if (mounted && !visible) {
      progress.value = withTiming(0, { duration: 230, easing: Easing.in(Easing.cubic) }, (fin) => {
        if (fin) runOnJS(finishClose)();
      });
    }
  }, [mounted, visible]); // eslint-disable-line react-hooks/exhaustive-deps

  const scrimStyle = useAnimatedStyle(() => ({ opacity: progress.value }));
  const sheetStyle = useAnimatedStyle(() => ({
    transform: [{ translateY: (1 - progress.value) * (sheetH.value || 600) }],
  }));

  if (!mounted) return null;

  return (
    <Modal visible transparent animationType="none" onRequestClose={onClose} statusBarTranslucent>
      {/* O Modal não sobe com o teclado (iOS nunca; Android edge-to-edge não
          redimensiona a janela): o padding encolhe o scrim (e, se preciso, o sheet)
          p/ o campo e os botões ficarem acima dele. É o KeyboardAvoidingView do
          keyboard-controller: o do RN não devolvia o padding ao fechar o teclado. */}
      <KeyboardAvoidingView behavior="padding" style={{ flex: 1 }}>
        <Animated.View style={[{ flex: 1, backgroundColor: colors.scrim }, scrimStyle]}>
          <Pressable style={{ flex: 1 }} onPress={onClose} />
          <Animated.View
            onLayout={(e) => {
              // Só captura a altura enquanto aberto — congela a base do slide
              // durante o fechamento p/ a saída não saltar se o conteúdo mudar.
              if (visible) sheetH.value = e.nativeEvent.layout.height;
            }}
            style={[
              {
                backgroundColor: colors.surface,
                borderTopLeftRadius: radius.sheet,
                borderTopRightRadius: radius.sheet,
                maxHeight: '90%',
              },
              sheetStyle,
            ]}
          >
            {/* Grab handle */}
            <View style={{ alignItems: 'center', paddingTop: 8 }}>
              <View style={{ width: 38, height: 5, borderRadius: 3, backgroundColor: '#DADADA' }} />
            </View>

            {title ? (
              <View
                style={{
                  flexDirection: 'row',
                  alignItems: 'center',
                  paddingHorizontal: 16,
                  paddingTop: 8,
                  paddingBottom: 12,
                }}
              >
                <Text size="xl" weight="bold" style={{ flex: 1 }}>
                  {title}
                </Text>
                <Pressable onPress={onClose} hitSlop={8}>
                  <Icon name="x" size={22} color={colors.fgMuted} />
                </Pressable>
              </View>
            ) : null}

            <View style={{ flexShrink: 1 }}>{children}</View>

            {footer ? (
              <View
                style={[
                  {
                    backgroundColor: colors.surface,
                    paddingHorizontal: 16,
                    paddingTop: 12,
                    paddingBottom: 16 + footerInset,
                  },
                  shadows.up,
                ]}
              >
                {footer}
              </View>
            ) : null}
          </Animated.View>
        </Animated.View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

export default BottomSheet;
