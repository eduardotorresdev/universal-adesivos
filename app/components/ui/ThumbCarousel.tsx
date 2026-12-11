/** Carrossel de miniaturas — portado de `ThumbCarousel` (ui.jsx). */
import React, { useEffect, useRef } from 'react';
import { Pressable, ScrollView, ImageSourcePropType } from 'react-native';
import { colors } from '@/theme';
import { ProductImage } from './ProductImage';

export function ThumbCarousel({
  source,
  sources,
  count = 6,
  active = 0,
  size = 68,
  gap = 10,
  variant = 'light',
  padLeft = 0,
  padRight = 0,
  onSelect,
}: {
  /** Imagem única, repetida em `count` thumbs (modo legado/placeholder). */
  source?: ImageSourcePropType;
  /** Galeria real: uma thumb por entrada. Quando presente, ignora `source`/`count`. */
  sources?: ImageSourcePropType[];
  count?: number;
  active?: number;
  size?: number;
  gap?: number;
  variant?: 'light' | 'dark';
  /** Padding inicial/final do conteúdo — permite o carrossel sangrar a largura total. */
  padLeft?: number;
  padRight?: number;
  onSelect?: (i: number) => void;
}) {
  // Galeria real tem precedência sobre o modo de imagem única repetida.
  const items: (ImageSourcePropType | undefined)[] = sources ?? Array.from({ length: count }, () => source);
  const scrollRef = useRef<ScrollView>(null);
  const viewportW = useRef(0); // largura visível (preenchida no onLayout)
  const scrollX = useRef(0); // offset horizontal atual (atualizado no onScroll)

  // Auto-scroll "trazer à vista (mínimo)": só rola se o item ativo estiver fora
  // da viewport, e apenas o necessário para encostá-lo na borda (com um respiro).
  // Dispara tanto no swipe da imagem grande (via prop `active`) quanto no tap de
  // um thumb — ambos os caminhos ficam sincronizados.
  const EDGE = gap; // respiro p/ não encostar flush na borda
  useEffect(() => {
    const vp = viewportW.current;
    if (!vp) return;
    const stride = size + gap;
    const start = padLeft + active * stride;
    const end = start + size;
    const left = scrollX.current;
    const right = left + vp;
    let x: number;
    if (start - EDGE < left) x = Math.max(0, start - EDGE); // entrou pela esquerda
    else if (end + EDGE > right) x = end + EDGE - vp; // entrou pela direita
    else return; // já visível: não rola
    scrollRef.current?.scrollTo({ x, animated: true });
  }, [active, size, gap, padLeft, EDGE]);

  return (
    <ScrollView
      ref={scrollRef}
      testID="thumb-carousel"
      onLayout={(e) => {
        viewportW.current = e.nativeEvent.layout.width;
      }}
      onScroll={(e) => {
        scrollX.current = e.nativeEvent.contentOffset.x;
      }}
      scrollEventThrottle={16}
      horizontal
      showsHorizontalScrollIndicator={false}
      style={{ width: '100%' }}
      contentContainerStyle={{ gap, paddingLeft: padLeft, paddingRight: padRight }}
    >
      {items.map((item, i) => {
        const on = i === active;
        const inactiveBorder = variant === 'dark' ? 'rgba(255,255,255,0.18)' : colors.border;
        return (
          <Pressable
            key={i}
            testID={`thumb-${i}`}
            onPress={() => onSelect?.(i)}
            style={{
              width: size,
              height: size,
              borderRadius: 9,
              borderWidth: 2,
              borderColor: on ? colors.primary : inactiveBorder,
              overflow: 'hidden',
            }}
          >
            {/* Raio interno = raio externo − borderWidth, senão os cantos quadrados
                da imagem vazam a borda arredondada (clipe pelo raio externo no RN). */}
            <ProductImage source={item} radius={7} style={{ width: '100%', height: '100%' }} />
          </Pressable>
        );
      })}
    </ScrollView>
  );
}

export default ThumbCarousel;
