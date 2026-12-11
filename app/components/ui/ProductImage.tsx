/** Imagem de produto com placeholder — portado de `ProdImg` (ui.jsx). */
import React from 'react';
import { Image, View, ViewStyle, StyleProp, ImageSourcePropType } from 'react-native';
import { Icon } from './Icon';

export function ProductImage({
  source,
  style,
  radius = 0,
  fit = 'cover',
}: {
  source?: ImageSourcePropType;
  style?: StyleProp<ViewStyle>;
  radius?: number;
  /** `contain` mostra a foto inteira (tela do produto); `cover` preenche a caixa (cards). */
  fit?: 'cover' | 'contain';
}) {
  return (
    <View
      style={[
        { backgroundColor: fit === 'contain' ? '#F2F2F2' : '#EEEEEE', borderRadius: radius, overflow: 'hidden', alignItems: 'center', justifyContent: 'center' },
        style,
      ]}
    >
      {source ? (
        <Image
          source={source}
          resizeMode={fit}
          // Android: decodifica o JPEG já reduzido ao tamanho da view, em vez do
          // bitmap original inteiro por card (#178 — app morria por memória ao rolar).
          resizeMethod="resize"
          // Sem o fade de 300ms do Android: com `resize` o bitmap é por tamanho de
          // view, então a Lightbox redecodifica a foto do card — o fade apareceria
          // como flash cinza no meio do morph.
          fadeDuration={0}
          style={{ width: '100%', height: '100%' }}
        />
      ) : (
        <Icon name="tag" size={26} stroke={1.5} color="rgba(150,150,150,0.5)" />
      )}
    </View>
  );
}

export default ProductImage;
