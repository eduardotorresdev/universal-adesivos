/**
 * Visualizador de fotos em tela cheia (#111): abre na foto ativa, desliza entre as fotos,
 * pinça amplia (até 4×, com arrasto enquanto ampliada), toque duplo alterna 1× ↔ 2×.
 * Fecha pelo botão ou pelo voltar do Android. Sem dependência nova: Modal + FlatList
 * paginada + gesture-handler/reanimated (os mesmos da Lightbox).
 */
import React, { useEffect, useState } from 'react';
import { setStatusBarStyle, StatusBar } from 'expo-status-bar';
import { FlatList, ImageSourcePropType, Modal, Pressable, View, useWindowDimensions } from 'react-native';
import { Gesture, GestureDetector, GestureHandlerRootView } from 'react-native-gesture-handler';
import Animated, { runOnJS, useAnimatedStyle, useSharedValue, withTiming } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Icon, ProductImage, Text } from '@/components/ui';

const MAX_ZOOM = 4;

function FotoZoom({
  source,
  width,
  height,
  onZoomChange,
}: {
  source: ImageSourcePropType;
  width: number;
  height: number;
  onZoomChange: (zoomed: boolean) => void;
}) {
  const scale = useSharedValue(1);
  const savedScale = useSharedValue(1);
  const tx = useSharedValue(0);
  const ty = useSharedValue(0);
  const savedTx = useSharedValue(0);
  const savedTy = useSharedValue(0);
  const [zoomed, setZoomed] = useState(false);

  const marcar = (z: boolean) => {
    setZoomed(z);
    onZoomChange(z);
  };

  const reset = () => {
    'worklet';
    scale.value = withTiming(1);
    savedScale.value = 1;
    tx.value = withTiming(0);
    ty.value = withTiming(0);
    savedTx.value = 0;
    savedTy.value = 0;
    runOnJS(marcar)(false);
  };

  // Mantém a foto ampliada sem sair da tela: o deslocamento máximo é a sobra de cada lado.
  const clamp = (v: number, s: number, size: number) => {
    'worklet';
    const max = ((s - 1) * size) / 2;
    return Math.min(max, Math.max(-max, v));
  };

  const pinch = Gesture.Pinch()
    .onUpdate((e) => {
      scale.value = Math.min(MAX_ZOOM, Math.max(1, savedScale.value * e.scale));
    })
    .onEnd(() => {
      if (scale.value < 1.05) {
        reset();
        return;
      }
      savedScale.value = scale.value;
      tx.value = clamp(tx.value, scale.value, width);
      ty.value = clamp(ty.value, scale.value, height);
      savedTx.value = tx.value;
      savedTy.value = ty.value;
      runOnJS(marcar)(true);
    });

  // Só com zoom: em 1× o arrasto horizontal fica com a FlatList (trocar de foto).
  const pan = Gesture.Pan()
    .enabled(zoomed)
    .onUpdate((e) => {
      tx.value = clamp(savedTx.value + e.translationX, scale.value, width);
      ty.value = clamp(savedTy.value + e.translationY, scale.value, height);
    })
    .onEnd(() => {
      savedTx.value = tx.value;
      savedTy.value = ty.value;
    });

  const doubleTap = Gesture.Tap()
    .numberOfTaps(2)
    .onEnd(() => {
      if (savedScale.value > 1) {
        reset();
      } else {
        scale.value = withTiming(2);
        savedScale.value = 2;
        runOnJS(marcar)(true);
      }
    });

  const style = useAnimatedStyle(() => ({
    transform: [{ translateX: tx.value }, { translateY: ty.value }, { scale: scale.value }],
  }));

  return (
    <GestureDetector gesture={Gesture.Simultaneous(pinch, pan, doubleTap)}>
      <Animated.View style={[{ width, height }, style]}>
        <ProductImage source={source} fit="contain" style={{ width, height, backgroundColor: 'transparent' }} />
      </Animated.View>
    </GestureDetector>
  );
}

export function FotoViewer({
  visible,
  images,
  initialIndex = 0,
  title,
  onClose,
}: {
  visible: boolean;
  images: ImageSourcePropType[];
  initialIndex?: number;
  /** Nome do produto, para o rótulo de acessibilidade das fotos. */
  title?: string;
  onClose: () => void;
}) {
  const { width, height } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const [index, setIndex] = useState(initialIndex);
  const [zoomed, setZoomed] = useState(false);

  // Fundo preto: status bar clara enquanto aberto (#108). O pai só monta o viewer aberto.
  useEffect(() => {
    setStatusBarStyle('light');
    return () => setStatusBarStyle('dark');
  }, []);

  return (
    <Modal visible={visible} animationType="fade" onRequestClose={onClose} statusBarTranslucent>
      {/* Android: o Modal é outra janela e não herda o setStatusBarStyle da Activity. */}
      <StatusBar style="light" />
      <GestureHandlerRootView style={{ flex: 1, backgroundColor: '#000' }}>
        {visible ? (
          <FlatList
            testID="foto-viewer"
            data={images}
            horizontal
            pagingEnabled
            scrollEnabled={!zoomed}
            showsHorizontalScrollIndicator={false}
            initialScrollIndex={initialIndex}
            getItemLayout={(_, i) => ({ length: width, offset: width * i, index: i })}
            keyExtractor={(_, i) => String(i)}
            onMomentumScrollEnd={(e) => setIndex(Math.round(e.nativeEvent.contentOffset.x / width))}
            renderItem={({ item, index: i }) => (
              <View accessible accessibilityLabel={`Foto ${i + 1} de ${images.length}${title ? ` de ${title}` : ''}`}>
                <FotoZoom source={item} width={width} height={height} onZoomChange={setZoomed} />
              </View>
            )}
          />
        ) : null}
        <View
          pointerEvents="box-none"
          style={{
            position: 'absolute',
            top: insets.top + 8,
            left: 16,
            right: 16,
            flexDirection: 'row',
            alignItems: 'center',
            justifyContent: 'space-between',
          }}
        >
          <Text size={14} weight="semibold" color="rgba(255,255,255,0.85)">
            {images.length > 1 ? `${index + 1} / ${images.length}` : ''}
          </Text>
          <Pressable
            testID="foto-viewer-fechar"
            onPress={onClose}
            accessibilityRole="button"
            accessibilityLabel="Fechar fotos"
            hitSlop={12}
            style={{
              width: 40,
              height: 40,
              borderRadius: 20,
              alignItems: 'center',
              justifyContent: 'center',
              backgroundColor: 'rgba(255,255,255,0.15)',
            }}
          >
            <Icon name="x" size={20} color="#fff" />
          </Pressable>
        </View>
      </GestureHandlerRootView>
    </Modal>
  );
}

export default FotoViewer;
