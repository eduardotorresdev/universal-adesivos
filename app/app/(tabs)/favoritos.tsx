/** Favoritos — lista vertical de produtos salvos (+ skeleton + empty). */
import React from 'react';
import { View, ScrollView } from 'react-native';
import { router } from 'expo-router';
import { embalagemPadrao } from '@/lib/precoUnitario';
import { colors, radius, shadows } from '@/theme';
import { Text, FavRow, Skeleton, Icon, confirmRemoveFromFavorites } from '@/components/ui';
import { AppHeader } from '@/components/AppHeader';
import { useCart } from '@/modules/cart';
import { useFavorites, useFavoritesList } from '@/modules/favorites';

export default function FavoritosScreen() {
  const { toggle: toggleFavorite } = useFavorites();
  const { products: items, isLoading: loading, isEmpty } = useFavoritesList();
  const { add, lineFor, setQty, remove } = useCart();

  const setLineQty = (p: (typeof items)[number], v: number) => {
    if (v <= 0) {
      remove(p.id);
    } else if (lineFor(p.id)) {
      setQty(p.id, v);
    } else {
      // Mesma pré-seleção do catálogo: a embalagem mais econômica (#156).
      add({ product: p, quantidade_produto_id: p.pkgs[embalagemPadrao(p.pkgs)]?.id ?? 0, quantidade: v });
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <AppHeader title="Favoritos" showAccount={false} />

      {loading ? (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
          <Skeleton width={120} height={14} />
          <View style={{ backgroundColor: colors.surface, borderRadius: radius.card, padding: 16, gap: 16, ...shadows.card }}>
            {[0, 1, 2, 3].map((i) => (
              <View key={i} style={{ flexDirection: 'row', gap: 12 }}>
                <Skeleton width={64} height={64} radius={8} />
                <View style={{ flex: 1, gap: 8, paddingTop: 4 }}>
                  <Skeleton width="80%" height={15} />
                  <Skeleton width={88} height={16} />
                  <Skeleton width="100%" height={28} radius={999} />
                </View>
              </View>
            ))}
          </View>
        </ScrollView>
      ) : isEmpty ? (
        <EmptyState />
      ) : (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
          <Text size="md" color={colors.fgMuted} style={{ textAlign: 'right' }}>
            {items.length} itens salvos
          </Text>
          <View style={{ backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden', ...shadows.card }}>
            {items.map((p, i) => (
              <FavRow
                key={p.id}
                product={p}
                onPress={() => router.push(`/produto/${p.id}`)}
                onRemove={() => confirmRemoveFromFavorites(() => toggleFavorite(p.id))}
                qty={lineFor(p.id)?.qty ?? 0}
                onQtyChange={(v) => setLineQty(p, v)}
                last={i === items.length - 1}
              />
            ))}
          </View>
        </ScrollView>
      )}
    </View>
  );
}

function EmptyState() {
  return (
    <View style={{ flex: 1, paddingHorizontal: 32 }}>
      <View style={{ flex: 1 }} />
      <View style={{ alignItems: 'center', gap: 10 }}>
        <Icon name="heart" size={48} color={colors.borderStrong} />
        <Text size="lg" weight="bold">
          Nenhum favorito ainda
        </Text>
        <Text size="md" color={colors.fgMuted} style={{ textAlign: 'center' }}>
          Toque no coração dos produtos para salvá-los aqui.
        </Text>
      </View>
      <View style={{ flex: 2 }} />
    </View>
  );
}
