/** Card de produto do catálogo — portado de `ProductCard` (ui.jsx).
 *  Estados: normal, promo, lançamento (tema escuro), inCart (counter), favorito. */
import React, { useRef } from 'react';
import { Pressable, View } from 'react-native';
import Animated from 'react-native-reanimated';
import { colors, radius, shadows } from '@/theme';
import { Text } from './Text';
import { AnimatedPrice } from './Price';
import { precoUnitario } from '@/lib/precoUnitario';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import { FavButton } from './FavButton';
import { HighlightBadge } from './Badge';
import { AddToCart } from './Stepper';
import { ProductImage } from './ProductImage';
import { PackageSelector } from './PackageSelector';
import { Product, brl } from '@/mocks/products';
import { HeroController, useHeroCardStyle, ImageRect } from '@/components/heroTransition';

export type { ImageRect };

export function ProductCard({
  product,
  fav = false,
  qty = 0,
  pkgIndex = 0,
  onPress,
  onOpenDetails,
  onToggleFav,
  onQtyChange,
  onSelectPkg,
  onOpenPkgDrawer,
  hero,
}: {
  product: Product;
  fav?: boolean;
  qty?: number;
  pkgIndex?: number;
  /** Toque na imagem → abre a Lightbox. Recebe o rect da imagem (origem hero). */
  onPress?: (origin?: ImageRect) => void;
  /** Toque no título → abre a tela interna do produto. */
  onOpenDetails?: () => void;
  onToggleFav?: () => void;
  onQtyChange?: (v: number) => void;
  onSelectPkg?: (i: number) => void;
  onOpenPkgDrawer?: () => void;
  /** Controlador da transição hero da Lightbox (ver `useHeroTransition`). */
  hero?: HeroController;
}) {
  const dark = !!product.lanc;
  const precoVisivel = usePrecoVisivel();
  const exclusivo = !!product.exclusivo;
  const pk = product.pkgs[pkgIndex] ?? product.pkgs[0];
  const anyPrev = product.pkgs.some((p) => p.prev != null);

  const titleColor = dark ? colors.primary : colors.fg;

  const imgRef = useRef<View>(null);
  const handlePress = () => {
    if (!onPress) return;
    const node = imgRef.current;
    if (node) node.measureInWindow((x, y, width, height) => onPress({ x, y, width, height }));
    else onPress();
  };

  const { imageStyle: heroImgStyle, pillsStyle: heroPillsStyle } = useHeroCardStyle(hero, product.id);

  return (
    <View
      style={[
        {
          flex: 1,
          borderRadius: radius.card,
          backgroundColor: dark ? colors.surfaceInverse : colors.surface,
          overflow: 'hidden',
        },
        shadows.card,
        // Moldura premium — sinal de exclusividade, distinto do fundo escuro
        // do lançamento e do card padrão da promoção (ADR 0015, issue #123).
        exclusivo && { borderWidth: 1.5, borderColor: colors.premium },
      ]}
    >
      {/* Imagem — toque abre a Lightbox (origem da transição hero). */}
      <Pressable
        ref={imgRef}
        testID="product-card-image"
        onPress={handlePress}
        style={{ aspectRatio: 1, position: 'relative', backgroundColor: dark ? '#34343A' : undefined }}
      >
        <Animated.View style={[{ width: '100%', height: '100%' }, heroImgStyle]}>
          <ProductImage source={product.img} style={{ width: '100%', height: '100%' }} />
        </Animated.View>
        {/* Pills sobre a imagem — somem/voltam junto da transição hero. */}
        <Animated.View
          pointerEvents="box-none"
          style={[{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }, heroPillsStyle]}
        >
          <HighlightBadge
            exclusivo={product.exclusivo}
            promo={product.promo}
            lanc={product.lanc}
            style={{ position: 'absolute', top: 8, left: 8 }}
          />
          <FavButton on={fav} onToggle={onToggleFav} style={{ bottom: 8, right: 8 }} />
        </Animated.View>
      </Pressable>

      {/* Conteúdo */}
      <View style={{ padding: 10, gap: 8, flex: 1 }}>
        {/* Título — toque abre a tela interna do produto. */}
        <Pressable testID="product-card-details" onPress={onOpenDetails} style={{ gap: 2 }}>
          <Text size={14} weight="bold" numberOfLines={2} leading="tight" color={titleColor} style={{ minHeight: 35 }}>
            {product.title}
          </Text>
        </Pressable>

        <View style={{ minHeight: 32, justifyContent: 'center' }}>
          <PackageSelector
            pkgs={product.pkgs}
            selected={pkgIndex}
            onSelect={(i) => onSelectPkg?.(i)}
            onOpenDrawer={onOpenPkgDrawer}
            dark={dark}
          />
        </View>

        {/* Cadastro com aprovação: visitante/pendente vê o card sem preço e sem "Adicionar". */}
        {precoVisivel ? (<>
        <View style={{ minHeight: 40, justifyContent: 'flex-end' }}>
          <AnimatedPrice
            value={pk.price}
            prev={pk.prev}
            pkgIndex={pkgIndex}
            accent={dark}
            reserveStrike={anyPrev}
            unidade={precoUnitario(product.pkgs, pkgIndex)}
          />
        </View>

        {/* Preso ao rodapé: no grid, o card com pacote (2 linhas a mais de preço) e o de unidade alinham o botão. */}
        <View testID="product-card-acao" style={{ marginTop: 'auto' }}>
          <AddToCart
            value={qty}
            onChange={(v) => onQtyChange?.(v)}
            dark={dark}
            total={(pk?.quantidade ?? 1) > 1 ? `R$ ${brl(pk!.price)}` : undefined}
          />
        </View>
        </>) : null}
      </View>
    </View>
  );
}

export default ProductCard;
