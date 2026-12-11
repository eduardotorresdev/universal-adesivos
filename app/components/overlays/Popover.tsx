/**
 * Popover ancorado — primitivo reutilizável (conta, ordenação, …).
 *
 * Resolve o que os menus antigos não faziam (posição fixa top-right + fade):
 *  · placement esperto — abre abaixo do trigger por padrão e flipa acima quando
 *    falta espaço no viewport; alinha start/center/end com shift de colisão p/
 *    não tocar nas bordas (à la Radix/shadcn).
 *  · caret (triângulo) que acompanha o centro do trigger mesmo após o shift.
 *  · animação fade + slide-down (-8%→0) que emerge de TRÁS do trigger: o card
 *    desliza dentro de um container com `overflow:hidden` cuja borda fica na
 *    linha do trigger, então a parte que sobe além dela é cortada (o trigger,
 *    visível através do backdrop transparente, fica por cima).
 *
 * Mede o trigger via `anchorRef.measureInWindow` a cada abertura (sobrevive a
 * scroll). Reaproveita o padrão de exit-animation do Lightbox: mantém a árvore
 * montada (`mounted`) e desmonta só ao fim do close.
 */
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Modal, Pressable, View, useWindowDimensions } from 'react-native';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withTiming,
  runOnJS,
  Easing,
} from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors } from '@/theme';

export type Side = 'top' | 'bottom';
export type Align = 'start' | 'center' | 'end';

export type AnchorMeasure = { x: number; y: number; width: number; height: number };
export type CardSize = { width: number; height: number };
export type Insets = { top: number; bottom: number };

export type Placement = {
  top: number;
  left: number;
  side: Side;
  /** X do caret relativo à borda esquerda do card (segue o centro do trigger). */
  caretLeft: number;
};

/** Metade da base do caret + folga p/ não invadir o canto arredondado. */
const CARET_INSET = 14;
/** Fração da própria altura usada no slide de entrada/saída (spec: 8%). */
const SLIDE = 0.08;
/** Folga ao redor do card p/ o clip não cortar a sombra (lados/baixo). */
const SHADOW_MARGIN = 56;

const clamp = (v: number, lo: number, hi: number) => Math.min(Math.max(v, lo), hi);

/**
 * Geometria pura (testável) — dado o trigger, o tamanho do card, a janela e os
 * insets, decide lado (com flip), posição e offset do caret.
 */
export function computePlacement({
  anchor,
  card,
  win,
  insets,
  side = 'bottom',
  align = 'end',
  sideOffset = 8,
  pad = 12,
}: {
  anchor: AnchorMeasure;
  card: CardSize;
  win: { width: number; height: number };
  insets: Insets;
  side?: Side;
  align?: Align;
  sideOffset?: number;
  pad?: number;
}): Placement {
  const spaceBelow = win.height - insets.bottom - (anchor.y + anchor.height);
  const spaceAbove = anchor.y - insets.top;
  const needed = card.height + sideOffset;

  // Mantém o lado pedido; flipa só quando o outro tem mais espaço (à la Radix).
  const resolvedSide: Side =
    side === 'bottom'
      ? spaceBelow >= needed || spaceBelow >= spaceAbove
        ? 'bottom'
        : 'top'
      : spaceAbove >= needed || spaceAbove >= spaceBelow
        ? 'top'
        : 'bottom';

  let top =
    resolvedSide === 'bottom'
      ? anchor.y + anchor.height + sideOffset
      : anchor.y - sideOffset - card.height;
  // Garante on-screen mesmo quando nenhum lado cabe inteiro. Quando o card é
  // mais alto que o viewport (maxTop < minTop), prioriza a borda de cima
  // (deixa transbordar embaixo — caso genérico de menu muito alto, p/ scroll).
  const minTop = insets.top + pad;
  const maxTop = Math.max(minTop, win.height - insets.bottom - pad - card.height);
  top = clamp(top, minTop, maxTop);

  let left =
    align === 'start'
      ? anchor.x
      : align === 'center'
        ? anchor.x + anchor.width / 2 - card.width / 2
        : anchor.x + anchor.width - card.width;
  left = clamp(left, pad, win.width - pad - card.width);

  // Caret aponta para o centro do trigger, fora dos cantos arredondados.
  const caretLeft = clamp(anchor.x + anchor.width / 2 - left, CARET_INSET, card.width - CARET_INSET);

  return { top, left, side: resolvedSide, caretLeft };
}

/** Triângulo (quadrado girado 45°) renderizado atrás do card, que o mascara. */
function Caret({ side, left }: { side: Side; left: number }) {
  const down = side === 'top'; // card acima → caret aponta para baixo
  return (
    <View
      pointerEvents="none"
      style={{
        position: 'absolute',
        left: left - 7,
        width: 14,
        height: 14,
        backgroundColor: colors.surface,
        transform: [{ rotate: '45deg' }],
        ...(down
          ? { bottom: -6, borderBottomRightRadius: 3 }
          : { top: -6, borderTopLeftRadius: 3 }),
        shadowColor: '#000',
        shadowOffset: { width: down ? 2 : -2, height: down ? 2 : -2 },
        shadowOpacity: 0.05,
        shadowRadius: 5,
      }}
    />
  );
}

export function Popover({
  visible,
  onClose,
  anchorRef,
  side = 'bottom',
  align = 'end',
  sideOffset = 8,
  screenPadding = 12,
  caret = true,
  children,
}: {
  visible: boolean;
  onClose?: () => void;
  /** Ref ao trigger (View/Pressable). Medido via measureInWindow na abertura. */
  anchorRef?: React.RefObject<View | null>;
  side?: Side;
  align?: Align;
  sideOffset?: number;
  screenPadding?: number;
  caret?: boolean;
  /** O card em si (com seu próprio chrome: surface, raio, sombra, largura). */
  children: React.ReactNode;
}) {
  const win = useWindowDimensions();
  const insets = useSafeAreaInsets();

  const [mounted, setMounted] = useState(false);
  const [anchor, setAnchor] = useState<AnchorMeasure | null>(null);
  const [placement, setPlacement] = useState<Placement | null>(null);
  const [cardSize, setCardSize] = useState<CardSize | null>(null);

  const progress = useSharedValue(0);
  // Direção/altura do slide (lidas no worklet sem tocar JS).
  const dir = useSharedValue(-1);
  const cardH = useSharedValue(0);

  // Abertura: monta a árvore e mede o trigger (assíncrono).
  useEffect(() => {
    if (!visible) return;
    setMounted(true);
    const node = anchorRef?.current;
    if (node) {
      node.measureInWindow((x, y, width, height) => setAnchor({ x, y, width, height }));
    } else {
      // Sem âncora: cai p/ um ponto no topo-direito (mantém o componente usável).
      setAnchor({ x: win.width - 12, y: insets.top + 50, width: 0, height: 0 });
    }
  }, [visible]); // eslint-disable-line react-hooks/exhaustive-deps

  const finishClose = useCallback(() => {
    setMounted(false);
    setAnchor(null);
    setPlacement(null);
    setCardSize(null);
  }, []);

  // Fechamento: roda o slide reverso e só então desmonta.
  useEffect(() => {
    if (mounted && !visible) {
      progress.value = withTiming(0, { duration: 130, easing: Easing.in(Easing.cubic) }, (fin) => {
        if (fin) runOnJS(finishClose)();
      });
    }
  }, [mounted, visible]); // eslint-disable-line react-hooks/exhaustive-deps

  // Mede o card assim que monta — em paralelo ao measureInWindow do trigger,
  // sem esperar a âncora (corta um hop antes da animação começar).
  const onCardLayout = useCallback(
    (e: { nativeEvent: { layout: { width: number; height: number } } }) => {
      if (cardSize) return;
      const { width, height } = e.nativeEvent.layout;
      setCardSize({ width, height });
    },
    [cardSize],
  );

  // Com âncora + tamanho do card prontos, calcula o placement e JÁ dispara a
  // abertura no mesmo passo (sem useEffect extra dependente de re-render).
  useEffect(() => {
    if (!anchor || !cardSize || placement) return;
    const p = computePlacement({
      anchor,
      card: cardSize,
      win,
      insets,
      side,
      align,
      sideOffset,
      pad: screenPadding,
    });
    cardH.value = cardSize.height;
    dir.value = p.side === 'top' ? 1 : -1; // emerge de trás do trigger
    setPlacement(p);
    progress.value = 0;
    progress.value = withTiming(1, { duration: 160, easing: Easing.out(Easing.cubic) });
  }, [anchor, cardSize, placement]); // eslint-disable-line react-hooks/exhaustive-deps

  // Slide-down (-8%→0) + fade. O container de clip (abaixo) corta a parte que
  // sobe além da linha do trigger, então o card emerge de trás dele.
  const cardStyle = useAnimatedStyle(() => ({
    opacity: progress.value,
    transform: [{ translateY: dir.value * cardH.value * SLIDE * (1 - progress.value) }],
  }));

  if (!mounted) return null;

  // Geometria do clip: borda na linha do trigger (base p/ baixo, topo p/ cima),
  // larga/funda o bastante (SHADOW_MARGIN) p/ não cortar a sombra dos lados.
  const clip =
    placement && cardSize && anchor
      ? placement.side === 'bottom'
        ? {
            top: anchor.y + anchor.height, // linha de corte = base do trigger
            left: placement.left - SHADOW_MARGIN,
            width: cardSize.width + 2 * SHADOW_MARGIN,
            height: placement.top - (anchor.y + anchor.height) + cardSize.height + SHADOW_MARGIN,
            cardTop: placement.top - (anchor.y + anchor.height),
          }
        : {
            top: placement.top - SHADOW_MARGIN,
            left: placement.left - SHADOW_MARGIN,
            width: cardSize.width + 2 * SHADOW_MARGIN,
            height: anchor.y - (placement.top - SHADOW_MARGIN), // corte = topo do trigger
            cardTop: SHADOW_MARGIN,
          }
      : null;

  return (
    <Modal visible transparent animationType="none" onRequestClose={onClose} statusBarTranslucent>
      {/* `accessible={false}`: senão o Pressable do backdrop vira um único elemento de
          acessibilidade que funde os rótulos dos filhos (ex.: "Atendimento, Minha Conta,
          Sair da Conta") num só nó. Isso quebra leitores de tela e o E2E (cada item some
          como nó próprio). Mantendo-o não-acessível, cada item do menu fica individual. */}
      <Pressable style={{ flex: 1 }} onPress={onClose} accessible={false}>
        {!clip ? (
          // 1ª passada: card invisível só p/ medir o tamanho (renderiza já no
          // mount, em paralelo à medição do trigger — posição não importa).
          <View onLayout={onCardLayout} pointerEvents="none" style={{ position: 'absolute', top: 0, left: 0, opacity: 0 }}>
            {children}
          </View>
        ) : (
          // Já posicionado: clip na linha do trigger + card deslizando dentro.
          <View
            pointerEvents="box-none"
            style={{ position: 'absolute', top: clip.top, left: clip.left, width: clip.width, height: clip.height, overflow: 'hidden' }}
          >
            <Animated.View
              style={[{ position: 'absolute', top: clip.cardTop, left: SHADOW_MARGIN }, cardStyle]}
            >
              {/* Pressable interno captura o toque (vira responder), então o
                  backdrop não fecha. O caret vem DEPOIS do card (z acima) p/ a
                  sombra não cobri-lo; mesma cor → só o triângulo aparece. */}
              {/* `accessible={false}`: idem backdrop — este Pressable só captura o toque
                  p/ o card não fechar; não deve fundir os itens num único nó de a11y. */}
              <Pressable onPress={() => {}} accessible={false}>
                {children}
                {caret ? <Caret side={placement!.side} left={placement!.caretLeft} /> : null}
              </Pressable>
            </Animated.View>
          </View>
        )}
      </Pressable>
    </Modal>
  );
}

export default Popover;
