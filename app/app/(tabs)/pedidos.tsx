/** Meus pedidos — lista de pedidos (+ skeleton + empty + error). */
import React from 'react';
import { View, ScrollView, Pressable } from 'react-native';
import { router } from 'expo-router';
import { colors, radius, shadows } from '@/theme';
import { Text, StatusPill, Skeleton, ProductImage, Icon, Button } from '@/components/ui';
import { AppHeader } from '@/components/AppHeader';
import { brl } from '@/mocks/products';
import { useOrdersList, type OrderCardView } from '@/modules/orders';
import { contarItens } from '@/lib/plural';

export default function PedidosScreen() {
  const { orders, isLoading, isError, isEmpty, isGuest } = useOrdersList();

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <AppHeader title="Meus pedidos" />
      {isGuest ? (
        <MessageState
          icon="package"
          title="Entre para ver seus pedidos"
          subtitle="Acompanhe o status e repita pedidos anteriores em poucos toques."
          action={{ label: 'Entrar', onPress: () => router.push('/login') }}
        />
      ) : isLoading ? (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
          {[0, 1, 2].map((i) => (
            <View key={i} style={[{ backgroundColor: colors.surface, borderRadius: radius.card, padding: 14, gap: 14 }, shadows.card]}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                <Skeleton width={96} height={15} />
                <Skeleton width={42} height={13} />
              </View>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Skeleton width={120} height={36} radius={8} />
                <Skeleton width={84} height={18} />
              </View>
            </View>
          ))}
        </ScrollView>
      ) : isError ? (
        <MessageState icon="x" title="Não foi possível carregar" subtitle="Verifique sua conexão e tente novamente." />
      ) : isEmpty ? (
        <MessageState icon="package" title="Nenhum pedido ainda" subtitle="Seus pedidos aparecerão aqui assim que você comprar." />
      ) : (
        <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
          {orders.map((order) => (
            <OrderCard key={order.id} order={order} />
          ))}
        </ScrollView>
      )}
    </View>
  );
}

function OrderCard({ order }: { order: OrderCardView }) {
  return (
    <Pressable
      onPress={() => router.push(`/pedido/${order.id}`)}
      style={[{ backgroundColor: colors.surface, borderRadius: radius.card, padding: 14, gap: 12 }, shadows.card]}
    >
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        <Text size="base" weight="bold">
          Pedido #{order.id}
        </Text>
        <StatusPill label={order.statusLabel} tone={order.tone} />
        <View style={{ flex: 1 }} />
        <Text size="sm" color={colors.fgMuted}>
          {order.date}
        </Text>
      </View>
      <View style={{ flexDirection: 'row', alignItems: 'center' }}>
        <View style={{ flexDirection: 'row' }}>
          {order.thumbs.map((source, i) => (
            <ProductImage
              key={i}
              source={source}
              radius={8}
              style={{ width: 36, height: 36, marginLeft: i === 0 ? 0 : -8, borderWidth: 2, borderColor: colors.surface }}
            />
          ))}
        </View>
        <View style={{ flex: 1 }} />
        <View style={{ alignItems: 'flex-end' }}>
          <Text size="xs" color={colors.fgMuted}>
            {contarItens(order.count)}
          </Text>
          <Text size="base" weight="extrabold">
            R$ {brl(order.total)}
          </Text>
        </View>
        <Icon name="chevRight" size={18} color={colors.fgSubtle} />
      </View>
    </Pressable>
  );
}

function MessageState({
  icon,
  title,
  subtitle,
  action,
}: {
  icon: 'x' | 'package';
  title: string;
  subtitle: string;
  action?: { label: string; onPress: () => void };
}) {
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 32, gap: 10 }}>
      <Icon name={icon} size={48} color={colors.borderStrong} />
      <Text size="lg" weight="bold">
        {title}
      </Text>
      <Text size="md" color={colors.fgMuted} style={{ textAlign: 'center' }}>
        {subtitle}
      </Text>
      {action ? <Button label={action.label} onPress={action.onPress} style={{ alignSelf: 'center' }} /> : null}
    </View>
  );
}
