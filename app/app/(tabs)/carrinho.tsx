/** Carrinho — itens reais (buffer-convidado ↔ servidor via `useCart`), stepper,
 *  drawer de embalagem e "Limpar". Recomendação real do servidor logo abaixo dos
 *  itens (#94) e cupom real (#84) no rodapé. "Finalizar compra" só navega p/ revisão. */
import { hexesDe, resumoDe } from '@/lib/variacoes';
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { KeyboardAvoidingView } from 'react-native-keyboard-controller';
import { router, useLocalSearchParams } from 'expo-router';
import { colors, radius, shadows } from '@/theme';
import { Text, Button, Icon, Skeleton, CartRow, GiftRow, GiftProgressBar, CrossSellItem, CouponField, Toast, confirmClearCart } from '@/components/ui';
import { AppHeader } from '@/components/AppHeader';
import { PkgDrawer } from '@/components/overlays/PkgDrawer';
import { useCart, type CartLineView } from '@/modules/cart';
import { useRecommendations } from '@/modules/recommendations';
import { useBrindeVista, brindeCartSignature } from '@/modules/brinde';
import { brl } from '@/mocks';
import { contarItens } from '@/lib/plural';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import { useAuth } from '@/providers/AuthProvider';

export default function CarrinhoScreen() {
  const {
    itens,
    totais,
    cupom,
    brinde,
    count,
    isLoading,
    setQty,
    setEmbalagem,
    remove,
    clear,
    add,
    lineFor,
    applyCoupon,
    removeCoupon,
    couponPending,
    couponError,
  } = useCart();
  const [pkgDrawer, setPkgDrawer] = useState<CartLineView | undefined>();
  const produtoIds = useMemo(() => itens.map((l) => l.produto_id), [itens]);
  const { items: recommendations, reportView, addRecommended } = useRecommendations(
    produtoIds,
    add,
    brinde.ganho?.product.id,
  );

  // A recomendação mora no rodapé, logo acima do subtotal (proposta visual): a
  // lista é curta e fica sempre visível, então cada item conta como impressão
  // assim que renderiza (`reportView` já deduplica por cesta).
  useEffect(() => {
    recommendations.forEach(reportView);
  }, [recommendations, reportView]);

  // Vista do brinde: barra (progresso) e linha ganha contam uma impressão cada ao
  // renderizar; dedupe por assinatura de carrinho (mesma fonte da revisão).
  const brindeSignature = useMemo(() => brindeCartSignature(itens), [itens]);
  const { reportView: reportBrindeView } = useBrindeVista(brindeSignature);
  useEffect(() => {
    if (brinde.progresso) reportBrindeView(brinde.progresso.brindeId);
    if (brinde.ganho) reportBrindeView(brinde.ganho.brindeId);
  }, [brinde.progresso, brinde.ganho, reportBrindeView]);

  // Repetir pedido (#77): itens pulados (D3) e embalagens substituídas (D6) chegam
  // como params de navegação — hints efêmeros, não persistem em CartLineView.
  // repeatAt: a aba não remonta (irParaAba volta ao Tabs existente); o nonce dispara o aviso a cada Repetir.
  const { repeatSkipped, repeatChanged, repeatAt } = useLocalSearchParams<{
    repeatSkipped?: string;
    repeatChanged?: string;
    repeatAt?: string;
  }>();
  const [toastMessage, setToastMessage] = useState<string | null>(null);
  const changedIds = useMemo(
    () => new Set((repeatChanged ?? '').split(',').filter(Boolean).map(Number)),
    [repeatChanged],
  );

  useEffect(() => {
    const n = Number(repeatSkipped ?? 0);
    if (n > 0) {
      setToastMessage(`${n} ${n === 1 ? 'item indisponível foi removido' : 'itens indisponíveis foram removidos'}`);
    }
  }, [repeatSkipped, repeatAt]);

  const hideToast = useCallback(() => setToastMessage(null), []);
  const precoVisivel = usePrecoVisivel();
  const { status } = useAuth();

  // Cadastro com aprovação: sem preço não há carrinho (a API recusa o pedido); os itens ficam guardados.
  if (!precoVisivel) return <CarrinhoBloqueado pendente={status === 'authenticated'} />;

  if (isLoading) return <CartSkeleton />;

  if (itens.length === 0) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.bg }}>
        <AppHeader title="Carrinho" showAccount={false} />
        <View style={{ flex: 1, paddingHorizontal: 32 }}>
          <View style={{ flex: 1 }} />
          <View style={{ alignItems: 'center', gap: 10 }}>
            <Icon name="cart" size={48} color={colors.borderStrong} />
            <Text size="lg" weight="bold">Seu carrinho está vazio</Text>
            <Text size="md" color={colors.fgMuted} style={{ textAlign: 'center' }}>
              Que tal explorar o catálogo e encontrar seus adesivos?
            </Text>
            <Button label="Ver catálogo" onPress={() => router.navigate('/(tabs)')} style={{ alignSelf: 'center' }} />
          </View>
          <View style={{ flex: 2 }} />
        </View>
      </View>
    );
  }

  return (
    // O teclado não redimensiona a tela (Android edge-to-edge, iOS nunca) — sem isto
    // ele cobre o cupom e o rodapé inteiro.
    <KeyboardAvoidingView behavior="padding" style={{ flex: 1, backgroundColor: colors.bg }}>
      <AppHeader title="Carrinho" showAccount={false} rightLabel="Limpar" onRightLabel={() => confirmClearCart(clear)} />

      <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
        {brinde.progresso ? (
          <GiftProgressBar
            testID="gift-progress-bar"
            // O cliente vê o produto que vai ganhar, não o nome interno da regra (#119 B4).
            nome={brinde.progresso.product.title}
            falta={brinde.progresso.falta}
            ratio={brinde.progresso.ratio}
          />
        ) : null}
        {brinde.jaGanhoNoMes ? (
          <Text testID="brinde-ja-ganho-no-mes" size={13} weight="semibold" color={colors.fgMuted}>
            Você já ganhou este brinde este mês: {brinde.jaGanhoNoMes.product.title}.
          </Text>
        ) : null}

        <View style={{ backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden', ...shadows.card }}>
          {itens.map((l, i) => (
            <CartRow
              key={l.produto_id}
              product={l.product}
              qty={l.qty}
              pkgIndex={l.pkgIndex}
              onQty={(v) => (v <= 0 ? remove(l.produto_id) : setQty(l.produto_id, v))}
              onSelectPkg={(idx) => setEmbalagem(l.produto_id, l.product.pkgs[idx]?.id ?? 0)}
              onOpenDrawer={() => setPkgDrawer(l)}
              changedPkg={changedIds.has(l.produto_id)}
              detalhe={resumoDe(l.variacoes)} hexes={hexesDe(l.variacoes, l.product.variantes)}
              onEditVariacoes={l.variacoes?.length ? () => router.push(`/produto/${l.produto_id}`) : undefined}
              last={i === itens.length - 1 && !brinde.ganho}
            />
          ))}
          {brinde.ganho ? (
            <GiftRow
              testID="gift-row"
              product={brinde.ganho.product}
              qtyBadge={brinde.ganho.quantidade > 1 ? brinde.ganho.quantidade : undefined}
              last
            />
          ) : null}
        </View>
      </ScrollView>

      {/* Footer fixo */}
      <View style={[{ backgroundColor: colors.surface, padding: 16, gap: 12 }, shadows.up]}>
        {recommendations.length > 0 ? (
          <View testID="cross-sell-section" style={{ gap: 9 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 7 }}>
              <Icon name="sparkles" size={15} color={colors.primary} />
              <Text size={13.5} weight="bold">
                Clientes também compraram
              </Text>
            </View>
            <View style={{ gap: 4 }}>
              {recommendations.map((item) => (
                <CrossSellItem
                  key={item.recomendacaoId}
                  testID={`cross-sell-item-${item.product.id}`}
                  product={item.product}
                  added={!!lineFor(item.product.id)}
                  onAdd={() => addRecommended(item.product)}
                />
              ))}
            </View>
          </View>
        ) : null}

        <CouponField
          applied={!!cupom}
          code={cupom?.codigo}
          discount={totais.desconto}
          onApply={applyCoupon}
          onRemove={removeCoupon}
          loading={couponPending}
          error={couponError}
        />

        <View style={{ gap: 4 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center' }}>
            <Text size="base" color={colors.fgMuted} style={{ flex: 1 }}>
              Subtotal · {contarItens(count)}
            </Text>
            <Text size="base" weight="semibold" color={colors.fg}>
              R$ {brl(totais.subtotal)}
            </Text>
          </View>
          {cupom && totais.desconto > 0 ? (
            <View style={{ flexDirection: 'row', alignItems: 'center' }}>
              <Text size="base" color={colors.fgMuted} style={{ flex: 1 }}>
                Cupom {cupom.codigo}
              </Text>
              <Text size="base" weight="semibold" color={colors.primary}>
                −R$ {brl(totais.desconto)}
              </Text>
            </View>
          ) : null}
          <View style={{ flexDirection: 'row', alignItems: 'center' }}>
            <Text size="base" weight="bold" style={{ flex: 1 }}>
              Total
            </Text>
            <Text size="xl" weight="extrabold">
              R$ {brl(totais.total)}
            </Text>
          </View>
        </View>
        <Button label="Finalizar compra" block height={48} iconRight="chevRight" onPress={() => router.push('/revisao')} />
      </View>

      <PkgDrawer
        visible={!!pkgDrawer}
        product={pkgDrawer?.product}
        selected={pkgDrawer?.pkgIndex ?? 0}
        onSelect={(i) =>
          pkgDrawer && setEmbalagem(pkgDrawer.produto_id, pkgDrawer.product.pkgs[i]?.id ?? 0)
        }
        onClose={() => setPkgDrawer(undefined)}
      />

      <Toast message={toastMessage} onHide={hideToast} />
    </KeyboardAvoidingView>
  );
}

function CartSkeleton() {
  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <AppHeader title="Carrinho" showAccount={false} />
      <ScrollView contentContainerStyle={{ padding: 16, gap: 12 }}>
        <View style={{ backgroundColor: colors.surface, borderRadius: 12, padding: 14, gap: 16 }}>
          {[0, 1, 2].map((i) => (
            <View key={i} style={{ flexDirection: 'row', gap: 12 }}>
              <Skeleton width={64} height={64} radius={8} />
              <View style={{ flex: 1, gap: 8, paddingTop: 4 }}>
                <Skeleton width="80%" height={15} />
                <Skeleton width={110} height={28} radius={999} />
              </View>
            </View>
          ))}
        </View>
      </ScrollView>
    </View>
  );
}

function CarrinhoBloqueado({ pendente }: { pendente: boolean }) {
  return (
    <View testID="carrinho-bloqueado" style={{ flex: 1, backgroundColor: colors.bg }}>
      <AppHeader title="Carrinho" showAccount={false} />
      <View style={{ flex: 1, paddingHorizontal: 32 }}>
        <View style={{ flex: 1 }} />
        <View style={{ alignItems: 'center', gap: 10 }}>
          <Icon name="cart" size={48} color={colors.borderStrong} />
          <Text size="lg" weight="bold" style={{ textAlign: 'center' }}>
            {pendente ? 'Seu cadastro está a caminho' : 'Preços para lojistas cadastrados'}
          </Text>
          <Text size="md" color={colors.fgMuted} style={{ textAlign: 'center' }}>
            {pendente
              ? 'Os preços e os pedidos ficam liberados assim que o seu cadastro for aprovado. A resposta chega por e-mail.'
              : 'Vendemos no atacado. Cadastre a sua loja para ver os preços e fazer pedidos.'}
          </Text>
          {pendente ? (
            <Button label="Ver catálogo" onPress={() => router.navigate('/(tabs)')} style={{ alignSelf: 'center' }} />
          ) : (
            <>
              <Button testID="carrinho-cadastrar" label="Quero me cadastrar" onPress={() => router.push('/cadastro')} style={{ alignSelf: 'center' }} />
              <Button label="Já tenho cadastro: Entrar" variant="ghost" onPress={() => router.push('/login')} style={{ alignSelf: 'center' }} />
            </>
          )}
        </View>
        <View style={{ flex: 2 }} />
      </View>
    </View>
  );
}
