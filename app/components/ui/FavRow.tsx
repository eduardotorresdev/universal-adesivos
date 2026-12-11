/** Linha de favorito — mesmo layout do `CartRow` (thumb + título + preço)
 *  p/ consistência visual, trocando stepper/embalagem pelas ações remover/adicionar.
 *  O título NÃO é truncado (o nome completo importa na lista de salvos). */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { AddToCart } from './Stepper';
import { Thumb } from './CartItems';
import { Product, brl } from '@/mocks/products';

export function FavRow({
  product,
  onPress,
  onRemove,
  qty,
  onQtyChange,
  last,
}: {
  product: Product;
  onPress?: () => void;
  onRemove?: () => void;
  qty?: number;
  onQtyChange?: (v: number) => void;
  last?: boolean;
}) {
  const pk = product.pkgs[0];
  return (
    <Pressable
      onPress={onPress}
      style={{
        gap: 8,
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <View style={{ flexDirection: 'row', gap: 12 }}>
        <Thumb product={product} />
        <View style={{ flex: 1, gap: 6 }}>
          <Text size="md" weight="bold" leading="snug">
            {product.title}
          </Text>
          <Text size="lg" weight="extrabold">
            R$ {brl(pk.price)}
          </Text>
        </View>
      </View>
      {/* Rodapé em largura total: Remover na borda esquerda do card, Adicionar na
          direita; ambos alinhados ao bottom. */}
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
        <Pressable onPress={onRemove} hitSlop={6}>
          <Text size="sm" weight="semibold" color={colors.fgMuted}>
            Remover
          </Text>
        </Pressable>
        <View style={{ width: 150 }}>
          <AddToCart value={qty ?? 0} onChange={onQtyChange ?? (() => {})} height={40} />
        </View>
      </View>
    </Pressable>
  );
}

export default FavRow;
