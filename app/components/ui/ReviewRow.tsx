/** Linha de item somente-leitura (revisão / detalhe do pedido) — screens-b.jsx. */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { ProductImage } from './ProductImage';
import { SwatchRow } from './Swatch';
import { Product, brl } from '@/mocks/products';
import { pkgLabel } from '@/lib/pkgLabel';

export function ReviewRow({
  product,
  qty,
  pkgIndex,
  detalhe,
  hexes,
  last,
}: {
  product: Product;
  qty: number;
  pkgIndex: number;
  /** Variações escolhidas (#180), ex. "2× KS / Azul · 1× ES / Preto". */
  detalhe?: string | null;
  /** Cores (hex) das variantes escolhidas. */
  hexes?: string[];
  last?: boolean;
}) {
  const pk = product.pkgs[pkgIndex];
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        gap: 12,
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <View>
        <ProductImage source={product.img} radius={8} style={{ width: 52, height: 52 }} />
        <View
          style={{
            position: 'absolute',
            top: -7,
            right: -7,
            minWidth: 20,
            height: 20,
            paddingHorizontal: 5,
            borderRadius: 10,
            backgroundColor: colors.surface,
            borderWidth: 1.5,
            borderColor: colors.border,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <Text size={11.5} weight="extrabold">
            {qty}
          </Text>
        </View>
      </View>
      <View style={{ flex: 1 }}>
        <Text size="md" weight="bold" numberOfLines={1}>
          {product.title}
        </Text>
        <Text size="sm" color={colors.fgMuted} style={{ marginTop: 2 }}>
          {pkgLabel(pk.label)}
        </Text>
        {detalhe ? (
          <View style={{ marginTop: 2, flexDirection: 'row', alignItems: 'center', gap: 6 }}>
            <SwatchRow hexes={hexes} />
            <Text size="sm" color={colors.fgMuted} style={{ flex: 1 }}>
              {detalhe}
            </Text>
          </View>
        ) : null}
      </View>
      <View style={{ alignItems: 'flex-end' }}>
        {pk.prev ? (
          <Text size="xs" color={colors.fgSubtle} style={{ textDecorationLine: 'line-through' }}>
            R$ {brl(pk.prev * qty)}
          </Text>
        ) : null}
        <Text size="base" weight="extrabold">
          R$ {brl(pk.price * qty)}
        </Text>
      </View>
    </View>
  );
}

export default ReviewRow;
