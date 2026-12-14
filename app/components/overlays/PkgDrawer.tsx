/** Drawer de seleção de embalagem (3+ opções) — "Embalagem", o mesmo nome do card (UX #157). */
import React, { useEffect, useState } from 'react';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors } from '@/theme';
import { BottomSheet, Text, PkgRadioList, ProductImage } from '@/components/ui';
import { Product } from '@/mocks/products';

export function PkgDrawer({
  visible,
  product,
  selected,
  onSelect,
  onClose,
}: {
  visible: boolean;
  product?: Product;
  selected: number;
  onSelect: (i: number) => void;
  onClose: () => void;
}) {
  // Segura o último produto enquanto fecha — o pai zera `product` junto com
  // `visible`, e sem isso o conteúdo colapsaria instantaneamente (altura muda
  // no meio da animação → o sheet "teleporta" em vez de deslizar p/ baixo).
  const [shown, setShown] = useState(product);
  useEffect(() => {
    if (product) setShown(product);
  }, [product]);

  const insets = useSafeAreaInsets();

  return (
    <BottomSheet visible={visible} title="Embalagem" onClose={onClose}>
      {shown ? (
        <View style={{ padding: 16, paddingBottom: 16 + insets.bottom, gap: 16 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <ProductImage source={shown.thumb ?? shown.img} radius={8} style={{ width: 40, height: 40 }} />
            <View>
              <Text size="md" weight="bold" numberOfLines={1}>
                {shown.title}
              </Text>
            </View>
          </View>
          <PkgRadioList
            pkgs={shown.pkgs}
            selected={selected}
            onSelect={(i) => {
              onSelect(i);
              onClose();
            }}
          />
        </View>
      ) : null}
    </BottomSheet>
  );
}

export default PkgDrawer;
