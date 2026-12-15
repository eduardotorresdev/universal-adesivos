/** Detalhe do pedido — pipeline, itens, resumo, repetir pedido (+ skeleton + error). */
import { hexesDe, resumoDe } from '@/lib/variacoes';
import React, { useCallback, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { setStatusBarStyle } from 'expo-status-bar';
import { colors, radius, shadows } from '@/theme';
import { Header, Text, Button, OrderPipeline, ReviewRow, GiftRow, Skeleton, Icon, Toast } from '@/components/ui';
import { useCart } from '@/modules/cart';
import { useOrderDetail, useRepeatOrder } from '@/modules/orders';
import { contarItens } from '@/lib/plural';
import { goBack, irParaAba } from '@/lib/navigation';

export default function PedidoDetalheScreen() {
  const insets = useSafeAreaInsets();
  const { id } = useLocalSearchParams<{ id: string }>();
  const orderId = Number(id);
  const { order, raw, items, resumo, pipeline, isLoading, isError } = useOrderDetail(orderId);
  const { clear, replaceAll } = useCart();
  const { repeat, isRepeating } = useRepeatOrder();
  const [toastMessage, setToastMessage] = useState<string | null>(null);
  const hideToast = useCallback(() => setToastMessage(null), []);

  // Header escuro (scope) → status bar com elementos claros enquanto a tela está
  // em foco; restaura o padrão escuro ao sair (mesmo padrão do AppHeader).
  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );

  async function handleRepeat() {
    if (!raw) return;
    try {
      const result = await repeat(raw, { clear, replaceAll });
      if (!result.ok) {
        setToastMessage('Nenhum item deste pedido está mais disponível');
        return;
      }
      irParaAba({
        pathname: '/(tabs)/carrinho',
        params: {
          repeatSkipped: String(result.skippedCount),
          repeatChanged: result.changedProductIds.join(','),
          repeatAt: String(Date.now()),
        },
      });
    } catch {
      setToastMessage('Não foi possível repetir o pedido. Verifique sua conexão e tente novamente.');
    }
  }

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Header title={order ? `Pedido #${order.id}` : 'Pedido'} variant="scope" showAccount={false} onBack={() => goBack('/(tabs)/pedidos')} />

      {isLoading && Number.isFinite(orderId) ? (
        <PedidoSkeleton />
      ) : isError || !order || !resumo || !pipeline ? (
        <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 32, gap: 10 }}>
          <Icon name="x" size={48} color={colors.borderStrong} />
          <Text size="lg" weight="bold">
            Não foi possível carregar o pedido
          </Text>
          <Text size="md" color={colors.fgMuted} style={{ textAlign: 'center' }}>
            Verifique sua conexão e tente novamente.
          </Text>
        </View>
      ) : (
        <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 16 + insets.bottom, gap: 16 }}>
          {/* Pipeline */}
          <Section title="Acompanhe seu pedido">
            {pipeline.cancelled ? (
              <View style={{ padding: 16, alignItems: 'center', gap: 8 }}>
                <View
                  style={{
                    width: 48,
                    height: 48,
                    borderRadius: 24,
                    alignItems: 'center',
                    justifyContent: 'center',
                    backgroundColor: colors.dangerSubtle,
                  }}
                >
                  <Icon name="x" size={24} color={colors.dangerStrong} />
                </View>
                <Text size="base" weight="bold">
                  Pedido cancelado
                </Text>
                <Text size="sm" color={colors.fgMuted} style={{ textAlign: 'center' }}>
                  Este pedido não seguirá para separação e entrega.
                </Text>
              </View>
            ) : (
              <View style={{ padding: 16 }}>
                <OrderPipeline active={pipeline.active} delivered={pipeline.delivered} times={pipeline.times} />
              </View>
            )}
          </Section>

          <Button
            label={isRepeating ? 'Repetindo...' : 'Repetir pedido'}
            icon="repeat"
            block
            height={48}
            loading={isRepeating}
            onPress={handleRepeat}
          />

          {/* Resumo */}
          <Section title="Resumo">
            <InfoRow label="Número do pedido" value={resumo.numero} />
            <InfoRow label="Realizado em" value={resumo.realizadoEm} />
            <InfoRow label="Entregue" value={resumo.entregue} />
            {resumo.economia ? <InfoRow label="Economia" value={resumo.economia} accent /> : null}
            {resumo.subtotal ? <InfoRow label="Subtotal" value={resumo.subtotal} /> : null}
            {resumo.cupom ? <InfoRow label={resumo.cupom.label} value={resumo.cupom.valor} accent /> : null}
            <InfoRow label="Total" value={resumo.total} bold last />
          </Section>

          {/* Itens */}
          <Section title={contarItens(items.length)}>
            {items.map((l, i) =>
              l.brinde ? (
                <GiftRow key={l.id} product={l.product} qtyBadge={l.qty > 1 ? l.qty : undefined} last={i === items.length - 1} />
              ) : (
                <ReviewRow key={l.id} product={l.product} qty={l.qty} pkgIndex={l.pkgIndex} detalhe={resumoDe(l.variacoes)} hexes={hexesDe(l.variacoes)} last={i === items.length - 1} />
              ),
            )}
          </Section>
        </ScrollView>
      )}

      <Toast message={toastMessage} onHide={hideToast} />
    </View>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <View style={{ gap: 8 }}>
      <Text size="base" weight="bold">
        {title}
      </Text>
      <View style={[{ backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden' }, shadows.card]}>
        {children}
      </View>
    </View>
  );
}

function InfoRow({ label, value, accent, bold, last }: { label: string; value: string; accent?: boolean; bold?: boolean; last?: boolean }) {
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        paddingVertical: 12,
        paddingHorizontal: 16,
        borderBottomWidth: last ? 0 : 1,
        borderBottomColor: colors.separator,
      }}
    >
      <Text size="md" color={colors.fgMuted} style={{ flex: 1 }}>
        {label}
      </Text>
      <Text size={bold ? 'xl' : 'md'} weight={bold ? 'extrabold' : 'semibold'} color={accent ? colors.success : colors.fg}>
        {value}
      </Text>
    </View>
  );
}

function PedidoSkeleton() {
  return (
    <ScrollView contentContainerStyle={{ padding: 16, gap: 16 }}>
      <Skeleton width={160} height={16} />
      <View style={{ backgroundColor: colors.surface, borderRadius: 12, padding: 16, gap: 18 }}>
        {[0, 1, 2, 3].map((i) => (
          <View key={i} style={{ flexDirection: 'row', gap: 14 }}>
            <Skeleton width={30} height={30} radius={15} />
            <View style={{ flex: 1, gap: 6 }}>
              <Skeleton width="50%" height={14} />
              <Skeleton width="70%" height={10} />
            </View>
          </View>
        ))}
      </View>
    </ScrollView>
  );
}
