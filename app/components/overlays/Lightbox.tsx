/** Lightbox de visualização rápida do produto (overlay sobre o catálogo). */
import React, { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Image, ImageSourcePropType, Modal, Platform, Pressable, View, useWindowDimensions } from 'react-native';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import Animated, {
  useSharedValue,
  useAnimatedStyle,
  withTiming,
  withSpring,
  withDelay,
  runOnJS,
  runOnUI,
  interpolate,
  Extrapolation,
  Easing,
  type SharedValue,
} from 'react-native-reanimated';
import { Gesture, GestureDetector, GestureHandlerRootView } from 'react-native-gesture-handler';
import { BlurView } from 'expo-blur';
import { setStatusBarStyle, StatusBar } from 'expo-status-bar';
import { LinearGradient } from 'expo-linear-gradient';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { radius } from '@/theme';
import { Text, Icon, ProductImage, ThumbCarousel, Button } from '@/components/ui';
import { HeroController, ImageRect } from '@/components/heroTransition';
import { Product } from '@/mocks/products';

const AnimatedBlurView = Animated.createAnimatedComponent(BlurView);

/** Mola suave e criticamente amortecida (sem bouncing). */
const SPRING = { dampingRatio: 1, duration: 360 } as const;
/** Deslocamento vertical do carrossel (~-5% do bloco) na entrada/saída. */
const THUMB_RISE = 8;
/** Métricas fixas usadas para posicionar o conteúdo de forma determinística. */
const GUTTER = 24; // padding lateral da imagem (igual ao card)
const COUNTER_H = 28; // altura ~ da pill "1 / 6"
const COUNTER_GAP = 8; // respiro entre contador e imagem
const THUMBS_H = 68; // altura do ThumbCarousel (size 68)
const THUMBS_GAP = 16; // respiro entre imagem e thumbs
const PINCA_H = 26; // altura ~ da pill "Pinça para ampliar"
/** Parâmetros do swipe horizontal (navegação entre imagens). */
const SWIPE_RATIO = 0.22; // fração da largura que aciona o snap
const SWIPE_VEL = 650; // px/s de velocidade que também aciona
const SWIPE_DUR = 260; // duração do snap (coerente com 240/360 do arquivo)
const EDGE_RESIST = 0.3; // resistência elástica ao arrastar além das bordas

type SlideAnim = Record<
  'activeSV' | 'pan' | 'dx' | 'dy' | 'heroT' | 'scale0' | 'imgOpacity' | 'zoomVisible',
  SharedValue<number>
>;

/** Uma foto da galeria. Só a central leva o morph (dx/dy/escala) e some quando a pinça assume. */
function Slide({
  index,
  source,
  rect,
  screenW,
  anim,
}: {
  index: number;
  source?: ImageSourcePropType;
  rect: { left: number; top: number; size: number };
  screenW: number;
  anim: SlideAnim;
}) {
  const { activeSV, pan, dx, dy, heroT, scale0, imgOpacity, zoomVisible } = anim;
  const style = useAnimatedStyle(() => {
    const centro = index === activeSV.value;
    const morph = centro ? 1 - heroT.value : 0;
    return {
      opacity: centro ? imgOpacity.value * (1 - zoomVisible.value) : 1,
      transform: [
        { translateX: (index - activeSV.value) * screenW + pan.value + dx.value * morph },
        { translateY: dy.value * morph },
        { scale: centro ? scale0.value + (1 - scale0.value) * heroT.value : 1 },
      ],
    };
  });
  return (
    <Animated.View
      testID={`lightbox-slide-${index}`}
      pointerEvents="none"
      style={[{ position: 'absolute', left: rect.left, top: rect.top, width: rect.size, height: rect.size }, style]}
    >
      <ProductImage source={source} radius={radius.card} style={{ width: '100%', height: '100%' }} />
    </Animated.View>
  );
}

export function Lightbox({
  visible,
  product,
  origin,
  topInset = 0,
  hero,
  onClose,
  onAdd,
  onDetails,
}: {
  visible: boolean;
  product?: Product;
  /** Rect (em coords de tela) da imagem de origem — transição hero a partir do card. */
  origin?: ImageRect;
  /** Altura (em repouso) do header flutuante do catálogo (header + barra de
   *  categorias). É o topo da camada de recorte da imagem (ver `geo`): a imagem do
   *  morph é mascarada a partir daí e desliza SOB o header (search + tabs) em vez
   *  de cobri-lo quando o card está parcialmente debaixo dele. Usa a altura em
   *  repouso; com a lista rolada o header comprime ~12px, então pode haver até
   *  ~12px de sobreposição durante o morph (<400ms) — tolerância aceita. */
  topInset?: number;
  /** Controlador da transição hero (ver `useHeroTransition`): a Lightbox o dirige
   *  para esconder/restaurar a imagem e as pills do card durante o morph. */
  hero?: HeroController;
  onClose: () => void;
  onAdd: () => void;
  onDetails: () => void;
}) {
  const precoVisivel = usePrecoVisivel();
  const insets = useSafeAreaInsets();
  const { width: screenW, height: screenH } = useWindowDimensions();
  // Altura da barra de CTAs (paddingTop 14 + botão 48 + paddingBottom inset+20).
  // A faixa recortada termina no topo dela; a imagem desliza SOB a barra.
  const bottomBarSpace = insets.bottom + 82;
  // Geometria DETERMINÍSTICA do morph (sem measureInWindow): a imagem ocupa um
  // rect fixo, derivado de screenW/insets/topInset, então seu box de layout fica
  // congelado durante toda a animação — o transform não corre contra reflow e
  // não há flick. O bloco [contador + imagem + thumbs] é centralizado na faixa
  // de conteúdo [topInset → topo dos CTAs], mantendo a imagem ~na posição antiga.
  // Segura o último produto enquanto fecha — o pai zera `product` ao fechar,
  // e sem isso o overlay desmontaria antes da animação de saída rodar.
  const [shown, setShown] = useState(product);
  // Galeria real do produto (#105); sem `images` (mocks) fica só a foto do card.
  const galeria = shown?.images?.length ? shown.images : [shown?.img];
  const COUNT = galeria.length;
  const geo = useMemo(() => {
    const imageSize = screenW - GUTTER * 2; // 1:1 (mesmo enquadramento do card)
    const bandTop = topInset;
    const bandBottom = screenH - bottomBarSpace;
    // Com uma foto só não há contador nem thumbs: o bloco é só a imagem, centralizada.
    const counterH = COUNT > 1 ? COUNTER_H + COUNTER_GAP : 0;
    const thumbsH = COUNT > 1 ? THUMBS_GAP + THUMBS_H : 0;
    const blockH = counterH + imageSize + thumbsH;
    const blockTop = bandTop + Math.max(0, (bandBottom - bandTop - blockH) / 2);
    const imageY = blockTop + counterH;
    return {
      imageSize,
      bandTop,
      counterY: blockTop,
      imageY,
      thumbsY: imageY + imageSize + THUMBS_GAP,
    };
  }, [screenW, screenH, topInset, bottomBarSpace, COUNT]);
  const [active, setActive] = useState(0);
  // Mantém a árvore montada durante a animação de fechamento.
  const [mounted, setMounted] = useState(visible);
  // Snapshot da origem junto do produto (também precisa sobreviver ao fechamento).
  const originRef = useRef(origin);
  useEffect(() => {
    if (product) {
      setShown(product);
      originRef.current = origin;
    }
  }, [product, origin]);

  const opened = useRef(false);

  const overlay = useSharedValue(0); // opacity do conjunto (backdrop + chrome)
  const heroT = useSharedValue(1); // 1 = posição/tamanho final; 0 = na imagem do card
  const imgOpacity = useSharedValue(0); // opacity da imagem grande
  const dx = useSharedValue(0); // translate p/ alinhar o centro com o card
  const dy = useSharedValue(0);
  const scale0 = useSharedValue(0.9); // escala inicial (tamanho do card / tamanho final)
  const thumbs = useSharedValue(0); // 0 = escondido (sobe + fade), 1 = visível
  const cta = useSharedValue(0); // opacity dos CTAs
  const pinca = useSharedValue(0); // opacity da pill "Pinça para ampliar"
  const pan = useSharedValue(0); // translateX do arrasto horizontal (carrossel)
  // Índice ativo na UI thread. O fim do swipe troca este valor e zera o `pan` no mesmo frame;
  // o `active` do React vem depois só para renderizar a janela de slides (keys estáveis).
  const activeSV = useSharedValue(0);
  // false entre o fim de um swipe e o React montar a janela nova: um 2º swipe nesse intervalo
  // levaria `activeSV` a um slide ainda não montado (fundo aparecendo). Bloqueia até alcançar.
  const janelaPronta = useSharedValue(true);
  const activeRef = useRef(0);
  activeRef.current = active;

  // Zoom da pinça estilo Instagram: SÓ pinça, a imagem acompanha os dedos (foco)
  // e VOLTA ao tamanho normal ao soltar (mola). Enquanto pinça, a imagem flutua
  // numa camada acima de toda a UI sobre um fundo escurecido. Só é habilitado
  // depois que o morph assenta (`interactive`).
  const zoom = useSharedValue(1); // escala atual (1 = enquadramento do card)
  const focalX = useSharedValue(0); // foco atual da pinça (coords locais da imagem)
  const focalY = useSharedValue(0);
  const focalStartX = useSharedValue(0); // foco no início do gesto (origem do zoom)
  const focalStartY = useSharedValue(0);
  // 1 = camada flutuante visível (cobre a imagem do morph). Shared value (UI
  // thread) p/ a troca ser no mesmo frame — a camada fica sempre montada, então
  // não há atraso de montagem (que causava o "pisca" no início da pinça).
  const zoomVisible = useSharedValue(0);
  const [interactive, setInteractive] = useState(false);

  useEffect(() => {
    if (visible) setMounted(true);
  }, [visible]);

  // Shared values do card de origem (estáveis). Toda escrita acontece nas
  // timelines abaixo, que rodam na UI thread (runOnUI) — nunca durante o render.
  // Fundo escuro (blur dark) sobre o catálogo claro: status bar clara enquanto montada (#108).
  useEffect(() => {
    if (!mounted) return;
    setStatusBarStyle('light');
    return () => setStatusBarStyle('dark');
  }, [mounted]);

  const cardId = hero?.cardId;
  const cardImg = hero?.cardImg;
  const cardPills = hero?.cardPills;

  useEffect(() => {
    if (visible) setMounted(true);
  }, [visible]);

  // Timeline de ABERTURA (UI thread). Recebe a geometria já calculada no JS.
  // Ordem seamless: pills do card somem → imagem do lightbox cobre o card →
  // imagem do card some → imagem cresce até o centro → no fim, pill "Pinça" entra.
  const playOpen = useCallback(
    (s: number, ox: number, oy: number, withCard: boolean, id: number) => {
      'worklet';
      scale0.value = s;
      dx.value = ox;
      dy.value = oy;
      pan.value = 0; // começa centralizado (sem arrasto residual)
      heroT.value = 0; // posiciona sobre o card
      pinca.value = 0;
      const onLifted = (fin?: boolean) => {
        'worklet';
        if (fin) {
          pinca.value = withTiming(1, { duration: 220 });
          runOnJS(setInteractive)(true);
        }
      };
      if (withCard && cardId && cardImg && cardPills) {
        cardId.value = id;
        cardPills.value = withTiming(0, { duration: 90 });
        imgOpacity.value = withDelay(90, withTiming(1, { duration: 1 }));
        cardImg.value = withDelay(90, withTiming(0, { duration: 1 }));
        heroT.value = withDelay(110, withSpring(1, SPRING, onLifted));
        overlay.value = withDelay(110, withTiming(1, { duration: 240 }));
        thumbs.value = withDelay(210, withSpring(1, SPRING));
        cta.value = withDelay(310, withTiming(1, { duration: 240 }));
      } else {
        imgOpacity.value = withTiming(1, { duration: 220 });
        heroT.value = withSpring(1, SPRING, onLifted);
        overlay.value = withTiming(1, { duration: 240 });
        thumbs.value = withDelay(100, withSpring(1, SPRING));
        cta.value = withDelay(200, withTiming(1, { duration: 240 }));
      }
    },
    [overlay, heroT, imgOpacity, dx, dy, scale0, thumbs, cta, pinca, pan, cardId, cardImg, cardPills],
  );

  // Reseta a pinça (sem animar) — usado ao fechar. Roda na UI thread.
  const resetZoom = useCallback(() => {
    'worklet';
    zoom.value = 1;
    zoomVisible.value = 0;
  }, [zoom, zoomVisible]);

  // Timeline de FECHAMENTO (UI thread). Backdrop + chrome lideram o fade; a
  // imagem volta ao card e, ao aterrissar, restaura a imagem do card ANTES de
  // ocultar a do lightbox; por fim as pills do card voltam e o overlay desmonta.
  const playClose = useCallback(
    (withCard: boolean) => {
      'worklet';
      resetZoom();
      pan.value = 0; // descarta arrasto em curso ao fechar
      pinca.value = withTiming(0, { duration: 120 });
      overlay.value = withTiming(0, { duration: 200 });
      thumbs.value = withTiming(0, { duration: 200 });
      cta.value = withTiming(0, { duration: 140 });
      if (!withCard) {
        // Sem destino no card: encolhe no próprio lugar enquanto some.
        dx.value = 0;
        dy.value = 0;
        scale0.value = 0.9;
        imgOpacity.value = withDelay(140, withTiming(0, { duration: 220 }));
      }
      // withTiming (não mola): o término coincide com o fim visual do movimento
      // (sem a cauda da mola), então a restauração/pills entram sem gap.
      heroT.value = withTiming(0, { duration: 300, easing: Easing.out(Easing.cubic) }, (fin) => {
        'worklet';
        if (!fin) return;
        if (cardImg) cardImg.value = 1; // restaura imagem do card (sob a do lightbox)
        imgOpacity.value = 0; // oculta a imagem do lightbox (card já cobre)
        heroT.value = 1; // reseta a transform p/ a próxima medição (já invisível)
        pinca.value = 0;
        if (cardPills) {
          cardPills.value = withTiming(1, { duration: 120 }, (f2) => {
            'worklet';
            if (f2 && cardId) cardId.value = null;
          });
        }
        runOnJS(setMounted)(false);
      });
    },
    [resetZoom, overlay, heroT, imgOpacity, thumbs, cta, pinca, pan, dx, dy, scale0, cardId, cardImg, cardPills],
  );

  useEffect(() => {
    // ABERTURA — o rect final é DETERMINÍSTICO (geo), sem medir nada. O rAF só
    // adia o worklet para depois do 1º paint (já em heroT=0). Toda escrita de
    // shared value ocorre na UI thread, nunca no render.
    if (mounted && visible && !opened.current) {
      opened.current = true;
      setActive(0);
      // Baixa as outras fotos já na abertura: o swipe rápido não cai no placeholder.
      galeria.slice(1).forEach((src) => {
        const uri = (src as { uri?: string } | undefined)?.uri;
        if (uri) Image.prefetch(uri)?.catch(() => {}); // `?.`: o mock de Image do jest devolve undefined
      });
      const raf = requestAnimationFrame(() => {
        const o = originRef.current;
        const withCard = !!(o && cardId && cardImg && cardPills);
        const fcx = GUTTER + geo.imageSize / 2; // centro do rect final
        const fcy = geo.imageY + geo.imageSize / 2;
        let s = 0.9;
        let ox = 0;
        let oy = 0;
        if (o) {
          s = o.width / geo.imageSize;
          ox = o.x + o.width / 2 - fcx;
          oy = o.y + o.height / 2 - fcy;
        }
        runOnUI(playOpen)(s, ox, oy, withCard, shown?.id ?? -1);
      });
      return () => cancelAnimationFrame(raf);
    }
    // FECHAMENTO
    if (mounted && !visible && opened.current) {
      opened.current = false;
      setInteractive(false);
      // Fora da 1ª foto o card mostra outra imagem: fecha sem morph (encolhe no lugar + fade).
      const withCard = !!(originRef.current && cardId && cardImg && cardPills) && activeRef.current === 0;
      runOnUI(playClose)(withCard);
    }
  }, [mounted, visible, shown, playOpen, playClose, cardId, cardImg, cardPills, geo]);

  const overlayStyle = useAnimatedStyle(() => ({ opacity: overlay.value }));
  const thumbsStyle = useAnimatedStyle(() => ({
    opacity: thumbs.value,
    transform: [{ translateY: (thumbs.value - 1) * THUMB_RISE }],
  }));
  const ctaStyle = useAnimatedStyle(() => ({ opacity: cta.value }));
  const pincaStyle = useAnimatedStyle(() => ({ opacity: pinca.value }));
  // Imagem flutuante (camada acima de tudo): escala seguindo os dedos. Mantendo
  // sob os dedos o ponto que estava no foco inicial F0: queremos exibir esse
  // ponto na posição do foco ATUAL F. Como o RN escala a partir do centro C,
  // screen = C + t + s*(p - C); impondo p = F0 e screen = F resulta em
  // t = (F - C) - s*(F0 - C). Assim, mover os dedos (F muda) arrasta a imagem
  // no MESMO sentido, e abrir/fechar a pinça amplia em torno do foco inicial.
  const half = geo.imageSize / 2;
  const zoomLayerStyle = useAnimatedStyle(() => ({ opacity: zoomVisible.value }));
  const zoomImageStyle = useAnimatedStyle(() => ({
    transform: [
      { translateX: focalX.value - half - zoom.value * (focalStartX.value - half) },
      { translateY: focalY.value - half - zoom.value * (focalStartY.value - half) },
      { scale: zoom.value },
    ],
  }));
  // Fundo escurece conforme amplia e some ao voltar a 1× (feel Instagram).
  const zoomDimStyle = useAnimatedStyle(() => ({
    opacity: interpolate(zoom.value, [1, 2.2], [0, 0.78], Extrapolation.CLAMP),
  }));

  // SÓ pinça, estilo Instagram: amplia seguindo os dedos e, ao soltar, volta
  // suavemente a 1×. Habilitada só após o morph assentar (`interactive`).
  const zoomGesture = useMemo(
    () =>
      Gesture.Pinch()
        .enabled(interactive)
        .onStart((e) => {
          focalStartX.value = e.focalX;
          focalStartY.value = e.focalY;
          focalX.value = e.focalX;
          focalY.value = e.focalY;
          zoomVisible.value = 1; // troca p/ a imagem flutuante (idêntica em 1×)
          pinca.value = 0; // esconde a dica enquanto amplia
        })
        .onUpdate((e) => {
          zoom.value = Math.max(1, e.scale);
          focalX.value = e.focalX;
          focalY.value = e.focalY;
        })
        .onEnd(() => {
          // Volta posição E escala ao original JUNTAS: levar o foco de volta ao
          // foco inicial faz o translate → 0 no MESMO instante em que a escala
          // → 1 (pois t = (F - C) - s*(F0 - C) → 0 quando F → F0 e s → 1), sem
          // o "flick" de reposicionamento que ocorria ao só reduzir a escala.
          const cfg = { duration: 240, easing: Easing.out(Easing.cubic) } as const;
          focalX.value = withTiming(focalStartX.value, cfg);
          focalY.value = withTiming(focalStartY.value, cfg);
          // Ao assentar, oculta a camada flutuante (em escala 1 as imagens
          // coincidem — sem flicker) e restaura a dica.
          zoom.value = withTiming(1, cfg, (fin) => {
            'worklet';
            if (!fin) return;
            zoomVisible.value = 0;
            pinca.value = withTiming(1, { duration: 180 });
          });
        }),
    [interactive, focalX, focalY, focalStartX, focalStartY, zoom, zoomVisible, pinca],
  );

  // Avança/retrocede o índice ativo com clamp nas bordas (carrossel finito). Roda
  // na JS thread (via runOnJS): dir +1 = próxima, -1 = anterior.
  // Toque na thumb e reabertura mudam o `active` pelo React: alinha a UI thread.
  useLayoutEffect(() => {
    activeSV.value = active;
    janelaPronta.value = true;
  }, [active, activeSV, janelaPronta]);

  // Handlers do swipe (worklets) — compartilhados pelo gesto da IMAGEM e pelo do
  // FUNDO, p/ que arrastar a partir de qualquer um role o carrossel. Trava nas
  // bordas: nos extremos o arrasto além do limite tem resistência elástica e
  // volta ao soltar (não é infinito).
  const onPanUpdate = useCallback(
    (e: { translationX: number }) => {
      'worklet';
      if (!janelaPronta.value) return;
      const t = e.translationX;
      // Arrastar "para trás" no início (t>0) ou "para frente" no fim (t<0) não tem
      // destino — aplica resistência elástica em vez de seguir 1:1.
      const a = activeSV.value;
      const overEdge = (a === 0 && t > 0) || (a === COUNT - 1 && t < 0);
      pan.value = overEdge ? t * EDGE_RESIST : t;
    },
    [activeSV, janelaPronta, pan, COUNT],
  );
  const onPanEnd = useCallback(
    (e: { translationX: number; velocityX: number }) => {
      'worklet';
      const passed =
        Math.abs(e.translationX) > screenW * SWIPE_RATIO || Math.abs(e.velocityX) > SWIPE_VEL;
      // Sentido a partir do deslocamento (ou da velocidade em flicks curtos).
      const dir = (e.translationX || e.velocityX) < 0 ? 1 : -1;
      const a = activeSV.value;
      const canMove = janelaPronta.value && (dir === 1 ? a < COUNT - 1 : a > 0);
      if (passed && canMove) {
        const cfg = { duration: SWIPE_DUR, easing: Easing.out(Easing.cubic) } as const;
        pan.value = withTiming(dir === 1 ? -screenW : screenW, cfg, (fin) => {
          'worklet';
          if (!fin) return;
          // Mesmo frame: o slide vizinho (já montado) vira o central e o arrasto zera.
          activeSV.value = a + dir;
          janelaPronta.value = false;
          pan.value = 0;
          runOnJS(setActive)(a + dir);
        });
      } else {
        // Sem destino (borda) ou abaixo do threshold: volta ao limite atual.
        pan.value = withSpring(0, SPRING);
      }
    },
    [activeSV, janelaPronta, screenW, pan, COUNT],
  );

  // Pan horizontal (1 dedo) com a navegação do carrossel. Builder porque uma
  // instância de gesto não pode atender dois GestureDetectors (imagem e fundo).
  // `.activeOffsetX` ativa só em arrasto horizontal claro; `maxPointers(1)` evita
  // disputa com a pinça (2 dedos).
  const makePan = useCallback(
    () =>
      Gesture.Pan()
        .enabled(interactive)
        .maxPointers(1)
        .activeOffsetX([-12, 12])
        .onUpdate(onPanUpdate)
        .onEnd(onPanEnd),
    [interactive, onPanUpdate, onPanEnd],
  );

  // Fechar ao tocar fora do conteúdo. Tap (não Pressable) p/ um arrasto não ser
  // confundido com toque.
  const closeTap = useMemo(
    () =>
      Gesture.Tap().onEnd((_e, success) => {
        if (success) runOnJS(onClose)();
      }),
    [onClose],
  );

  // IMAGEM: pan (navega) + pinça (zoom), mutuamente exclusivos via Race.
  const imageGesture = useMemo(() => Gesture.Race(makePan(), zoomGesture), [makePan, zoomGesture]);
  // FUNDO: arrastar horizontal navega o carrossel; um TAP (sem arrasto) fecha.
  // Exclusive dá prioridade ao pan — se não houver arrasto, o tap assume.
  const bgGesture = useMemo(() => Gesture.Exclusive(makePan(), closeTap), [makePan, closeTap]);

  if (!mounted || !shown) return null;

  return (
    <Modal visible transparent animationType="none" onRequestClose={onClose} statusBarTranslucent>
      {/* Android: o Modal é outra janela e não herda o setStatusBarStyle da Activity. */}
      <StatusBar style="light" />
      {/* GestureHandlerRootView próprio: o conteúdo de um Modal RN roda numa
          hierarquia nativa separada e os gestos não funcionam sem este wrapper. */}
      <GestureHandlerRootView style={absFill}>
      {/* Overlay: blur do catálogo + gradiente quente. O fade vai no PRÓPRIO BlurView,
          não num pai: no web, pai com opacity < 1 vira "backdrop root" e o Chrome não
          recompõe o backdrop-filter quando o fade termina — o catálogo ficava nítido. */}
      {/* Android: o BlurView (dimezis) derruba o app ("Underflow in restore" em
          PreDrawBlurController.updateBlur); lá fica só o gradiente escuro abaixo. */}
      {Platform.OS !== 'android' ? (
        <AnimatedBlurView
          intensity={22}
          tint="dark"
          experimentalBlurMethod="dimezisBlurView"
          style={[absFill, overlayStyle]}
        />
      ) : null}
      <Animated.View style={[{ ...absFill }, overlayStyle]}>
        <LinearGradient
          colors={['rgba(14,11,9,0.58)', 'rgba(14,11,9,0.46)', 'rgba(10,8,6,0.78)']}
          locations={[0, 0.3, 1]}
          style={absFill}
        />
      </Animated.View>

      {/* Fundo: arrastar horizontal aqui rola o carrossel (mesma navegação da
          imagem); só um TAP real fecha o lightbox. Pan tem prioridade sobre o
          tap (Exclusive), então um arrasto nunca é confundido com toque. */}
      <GestureDetector gesture={bgGesture}>
        <View style={absFill} />
      </GestureDetector>

      {/* Conteúdo — box-none deixa toques em áreas vazias chegarem ao fundo.
          Header, galeria e CTAs são posicionados em absoluto (não em coluna flex):
          a galeria ocupa a faixa [topInset → topo dos CTAs] e recorta a imagem ali,
          sem reflow de flex durante o morph. */}
      <View style={{ ...absFill }} pointerEvents="box-none">
        {/* Header — fixo no topo; dá fade junto com o backdrop (overlay).
            box-none deixa toques nas áreas vazias chegarem ao fundo (fechar). */}
        <Animated.View
          pointerEvents="box-none"
          style={[
            {
              position: 'absolute',
              top: 0,
              left: 0,
              right: 0,
              flexDirection: 'row',
              alignItems: 'flex-start',
              gap: 12,
              paddingTop: insets.top + 16,
              paddingLeft: 24,
              paddingRight: 16,
              paddingBottom: 12,
            },
            overlayStyle,
          ]}
        >
          <View style={{ flex: 1 }}>
            <Text
              size={19}
              weight="bold"
              tracking="tight"
              leading="tight"
              color="#fff"
              numberOfLines={2}
              style={{ marginTop: 3 }}
            >
              {shown.title}
            </Text>
          </View>
          <Pressable
            onPress={onClose}
            hitSlop={8}
            accessibilityRole="button"
            accessibilityLabel="Fechar"
            style={{
              width: 38,
              height: 38,
              borderRadius: 19,
              backgroundColor: 'rgba(255,255,255,0.16)',
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <Icon name="x" size={20} color="#fff" />
          </Pressable>
        </Animated.View>

        {/* (A) Camada de recorte da imagem. Faixa estática (nunca animada)
            mascarada à área de conteúdo do catálogo [topInset → topo dos CTAs]:
            a imagem é recortada aqui e desliza SOB o header e os CTAs em vez de
            cobri-los. O box de layout da imagem é fixo (left/top/width/height
            calculados em `geo`), então o transform do morph não corre contra
            reflow — sem flick. `box-none`: o toque na imagem chega ao
            GestureDetector da pinça; em áreas vazias passa para o fundo (fechar).
            O zoom em si NÃO acontece aqui (seria recortado pela faixa) — a pinça
            é desenhada na camada flutuante (Z), acima de toda a UI. */}
        <View
          pointerEvents="box-none"
          style={{
            position: 'absolute',
            top: geo.bandTop,
            bottom: bottomBarSpace,
            left: 0,
            right: 0,
            overflow: 'hidden',
          }}
        >
          {/* Janela de slides [anterior, atual, próxima], key = índice da foto: no fim do
              swipe o vizinho já montado vira o central sem remontar (#105). A posição vem
              de `activeSV` + `pan` na UI thread (ver `Slide`). Nas bordas o lado sem foto
              não é renderizado (carrossel finito). */}
          {[active - 1, active, active + 1]
            .filter((i) => i >= 0 && i < COUNT)
            .map((i) => (
              <Slide
                key={i}
                index={i}
                source={galeria[i]}
                rect={{ left: GUTTER, top: geo.imageY - geo.bandTop, size: geo.imageSize }}
                screenW={screenW}
                anim={{ activeSV, pan, dx, dy, heroT, scale0, imgOpacity, zoomVisible }}
              />
            ))}
          {/* Área de toque fixa da imagem: os slides se movem, os gestos ficam aqui. */}
          <GestureDetector gesture={imageGesture}>
            <View
              testID="lightbox-imagem"
              style={{
                position: 'absolute',
                left: GUTTER,
                top: geo.imageY - geo.bandTop,
                width: geo.imageSize,
                height: geo.imageSize,
              }}
            />
          </GestureDetector>
        </View>

        {/* (C) Contador — posição fixa acima da imagem; só dá fade (overlay) */}
        {COUNT > 1 && (
          <Animated.View
            pointerEvents="none"
            style={[
              { position: 'absolute', top: geo.counterY, left: GUTTER, flexDirection: 'row' },
              overlayStyle,
            ]}
          >
            <View
              style={{
                paddingVertical: 4,
                paddingHorizontal: 10,
                borderRadius: 999,
                backgroundColor: 'rgba(255,255,255,0.13)',
              }}
            >
              <Text size={12.5} weight="semibold" color="rgba(255,255,255,0.72)">
                {active + 1} / {COUNT}
              </Text>
            </View>
          </Animated.View>
        )}

        {/* (D) Pill "Pinça para ampliar" — ancorada à base-esquerda da imagem em
            repouso; entra só depois que o morph assenta (pincaStyle). */}
        <Animated.View
          pointerEvents="none"
          style={[
            {
              position: 'absolute',
              top: geo.imageY + geo.imageSize - PINCA_H - 12,
              left: GUTTER + 12,
              flexDirection: 'row',
              alignItems: 'center',
              gap: 5,
              paddingVertical: 5,
              paddingHorizontal: 10,
              borderRadius: 999,
              backgroundColor: 'rgba(0,0,0,0.5)',
            },
            pincaStyle,
          ]}
        >
          <Icon name="zoomIn" size={14} color="rgba(255,255,255,0.95)" />
          <Text size={12.5} color="rgba(255,255,255,0.9)">
            Pinça para ampliar
          </Text>
        </Animated.View>

        {/* (E) Carrossel de thumbs — posição fixa abaixo da imagem; fade + subida */}
        {COUNT > 1 && (
          <Animated.View
            pointerEvents="box-none"
            style={[{ position: 'absolute', top: geo.thumbsY, left: 0, right: 0 }, thumbsStyle]}
          >
            <ThumbCarousel
              sources={galeria}
              active={active}
              onSelect={setActive}
              variant="dark"
              padLeft={24}
              padRight={24}
            />
          </Animated.View>
        )}

        {/* Ações — fixas na base */}
        <Animated.View
          style={[
            {
              position: 'absolute',
              bottom: 0,
              left: 0,
              right: 0,
              flexDirection: 'row',
              gap: 12,
              paddingHorizontal: 20,
              paddingTop: 14,
              paddingBottom: insets.bottom + 20,
            },
            ctaStyle,
          ]}
        >
          {precoVisivel ? (
            <View style={{ flex: 1 }}>
              <Button label="Adicionar" icon="cart" block height={48} onPress={onAdd} />
            </View>
          ) : null}
          <View style={{ flex: 1 }}>
            <Button
              label="Ver detalhes"
              variant="dark"
              iconRight="chevRight"
              block
              height={48}
              style={{ backgroundColor: 'rgba(255,255,255,0.16)' }}
              onPress={onDetails}
            />
          </View>
        </Animated.View>
      </View>

      {/* (Z) Camada flutuante da pinça — acima de TODA a UI (estilo Instagram).
          Sempre montada (para a troca com a imagem do morph ser no mesmo frame,
          sem "pisca"); fica invisível em repouso via `zoomLayerStyle` (opacity
          0). Durante o gesto a imagem escala/segue os dedos sobre um fundo
          escurecido e, ao soltar, volta a 1×. A troca acontece em escala 1,
          quando as duas imagens coincidem. */}
      <Animated.View pointerEvents="none" style={[absFill, zoomLayerStyle]}>
        <Animated.View style={[absFill, { backgroundColor: '#000' }, zoomDimStyle]} />
        <Animated.View
          style={[
            {
              position: 'absolute',
              left: GUTTER,
              top: geo.imageY,
              width: geo.imageSize,
              height: geo.imageSize,
            },
            zoomImageStyle,
          ]}
        >
          <ProductImage source={galeria[active]} radius={radius.card} style={{ width: '100%', height: '100%' }} />
        </Animated.View>
      </Animated.View>
      </GestureHandlerRootView>
    </Modal>
  );
}

const absFill = {
  position: 'absolute' as const,
  top: 0,
  left: 0,
  right: 0,
  bottom: 0,
};

export default Lightbox;
