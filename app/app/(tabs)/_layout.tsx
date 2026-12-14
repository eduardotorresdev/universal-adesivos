/** Tabs com TabBar custom do design system. */
import React, { useEffect } from 'react';
import { router, Tabs } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { TabBar, TabId } from '@/components/ui';
import { useCart } from '@/modules/cart';
import { useFavorites } from '@/modules/favorites';
import { useOrdersEmAndamento } from '@/modules/orders';
import { useNeedsOnboarding } from '@/modules/onboarding';

const routeForTab: Record<TabId, string> = {
  home: 'index',
  fav: 'favoritos',
  orders: 'pedidos',
  cart: 'carrinho',
};

export default function TabsLayout() {
  const insets = useSafeAreaInsets();
  const { count: cartCount } = useCart();
  const { ids: favIds } = useFavorites();
  const ordersCount = useOrdersEmAndamento();
  const needsOnboarding = useNeedsOnboarding();

  // Primeiro acesso ao app (convidado) ou da conta no app (logado) → onboarding.
  useEffect(() => {
    if (needsOnboarding) router.push('/onboarding');
  }, [needsOnboarding]);

  return (
    <Tabs
      screenOptions={{ headerShown: false }}
      tabBar={({ state, navigation }) => {
        const current = state.routes[state.index].name;
        const active = (Object.entries(routeForTab).find(([, r]) => r === current)?.[0] ?? 'home') as TabId;
        return (
          <TabBar
            active={active}
            cartCount={cartCount}
            favCount={favIds.length}
            ordersCount={ordersCount}
            bottomInset={insets.bottom}
            onTab={(id) => navigation.navigate(routeForTab[id] as never)}
          />
        );
      }}
    >
      <Tabs.Screen name="index" />
      <Tabs.Screen name="favoritos" />
      <Tabs.Screen name="pedidos" />
      <Tabs.Screen name="carrinho" />
    </Tabs>
  );
}
