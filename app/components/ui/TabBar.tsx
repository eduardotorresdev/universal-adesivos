/** Barra de navegação inferior — portado de `TabBar` (ui.jsx). */
import React from 'react';
import { Pressable, View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';
import { IconName } from './icons';

export type TabId = 'home' | 'fav' | 'orders' | 'cart';

const TABS: { id: TabId; icon: IconName; label: string }[] = [
  { id: 'home', icon: 'home', label: 'Início' },
  { id: 'fav', icon: 'heart', label: 'Favoritos' },
  { id: 'orders', icon: 'orders', label: 'Pedidos' },
  { id: 'cart', icon: 'cart', label: 'Carrinho' },
];

export function TabBar({
  active,
  cartCount = 0,
  favCount = 0,
  ordersCount = 0,
  bottomInset = 0,
  onTab,
}: {
  active: TabId;
  cartCount?: number;
  favCount?: number;
  /** Pedidos em andamento do Cliente (#110). */
  ordersCount?: number;
  bottomInset?: number;
  onTab?: (id: TabId) => void;
}) {
  const badgeFor: Partial<Record<TabId, number>> = { cart: cartCount, fav: favCount, orders: ordersCount };
  return (
    <View
      style={{
        flexDirection: 'row',
        backgroundColor: colors.surface,
        borderTopWidth: 1,
        borderTopColor: colors.separator,
        paddingTop: 8,
        // O safe-area inset já é o respiro inferior; sem inset, usa a base de 8.
        paddingBottom: Math.max(8, bottomInset),
      }}
    >
      {TABS.map((t) => {
        const on = t.id === active;
        const color = on ? colors.primary : '#8E8E93';
        const badge = badgeFor[t.id] ?? 0;
        return (
          <Pressable
            key={t.id}
            onPress={() => onTab?.(t.id)}
            testID={`tab-${t.id}`}
            accessibilityRole="tab"
            accessibilityState={{ selected: on }}
            accessibilityLabel={t.id === 'orders' && badge > 0 ? `${t.label}, ${badge} em andamento` : t.label}
            style={{ flex: 1, alignItems: 'center', gap: 4 }}
          >
            <View>
              <Icon name={t.icon} size={24} color={color} fill={on && t.id === 'fav' ? color : 'none'} />
              {badge > 0 ? (
                <View
                  style={{
                    position: 'absolute',
                    top: -4,
                    right: -8,
                    minWidth: 16,
                    height: 16,
                    paddingHorizontal: 4,
                    borderRadius: 8,
                    backgroundColor: colors.danger,
                    alignItems: 'center',
                    justifyContent: 'center',
                  }}
                >
                  <Text size={11} weight="bold" color="#fff">
                    {badge}
                  </Text>
                </View>
              ) : null}
            </View>
            <Text size={11} color={color}>
              {t.label}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

export default TabBar;
