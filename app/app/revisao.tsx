/** Revisão do pedido — itens, resumo, dados convidado. Confirmar → sucesso.
 *  O cupom é aplicado só no carrinho; aqui ele aparece no resumo. */
import { hexesDe, resumoDe } from '@/lib/variacoes';
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { KeyboardAvoidingView } from 'react-native-keyboard-controller';
import { router, useFocusEffect } from 'expo-router';
import { setStatusBarStyle } from 'expo-status-bar';
import { colors, radius, shadows } from '@/theme';
import {
  Header,
  Text,
  Button,
  ReviewRow,
  GiftRow,
  FormField,
  Input,
  Icon,
} from '@/components/ui';
import { useCart, couponMessage } from '@/modules/cart';
import { useCheckout } from '@/modules/checkout';
import { useBrindeVista, brindeCartSignature } from '@/modules/brinde';
import { useOptinWhatsappPreferido } from '@/modules/onboarding';
import { useAuth } from '@/providers/AuthProvider';
import { brl } from '@/mocks';
import { contarItens } from '@/lib/plural';
import { maskTelefone } from '@/lib/telefone';
import { goBack } from '@/lib/navigation';
import { useFooterInset } from '@/lib/keyboard';

export default function RevisaoScreen() {
  const footerInset = useFooterInset();
  const {
    itens,
    totais,
    cupom,
    brinde,
    count: totalItems,
    clear,
  } = useCart();
  const { isAuthenticated } = useAuth();
  const checkout = useCheckout();

  // Revisão só exibe o brinde ganho (progresso é do carrinho — server é a verdade,
  // ADR 0014). Vista da linha ganha aqui também; o dedupe por assinatura de carrinho
  // (mesma fonte do carrinho) evita contar a impressão duas vezes entre as telas.
  const brindeSignature = useMemo(() => brindeCartSignature(itens), [itens]);
  const { reportView: reportBrindeView } = useBrindeVista(brindeSignature);
  useEffect(() => {
    if (brinde.ganho) reportBrindeView(brinde.ganho.brindeId);
  }, [brinde.ganho, reportBrindeView]);

  const [nome, setNome] = useState('');
  const [telefone, setTelefone] = useState('');
  // Opt-in de WhatsApp do convidado (ADR 0016) — só existe no fluxo guest.
  // Pré-marcado se o convidado aceitou no onboarding; continua desmarcável aqui.
  const optinPreferido = useOptinWhatsappPreferido();
  const [optinWhatsapp, setOptinWhatsapp] = useState(false);
  useEffect(() => {
    if (optinPreferido) setOptinWhatsapp(true);
  }, [optinPreferido]);

  // Header escuro (scope) → status bar com elementos claros enquanto a tela está
  // em foco; restaura o padrão escuro ao sair (mesmo padrão de pedido/[id].tsx).
  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );
  const [staleError, setStaleError] = useState(false);
  const [networkError, setNetworkError] = useState(false);
  const [checkoutCouponError, setCheckoutCouponError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const guestReady = isAuthenticated || (nome.trim().length > 0 && telefone.trim().length > 0);

  async function handleConfirm() {
    if (!guestReady) return;
    setLoading(true);
    setStaleError(false);
    setNetworkError(false);
    setCheckoutCouponError(null);
    try {
      const result = await checkout.submit(
        itens,
        { nome, telefone, optinWhatsapp },
        {
          isAuthenticated,
          onSuccessClearCart: clear,
          brindeExibido: brinde.ganho,
        },
      );
      if (result.ok) {
        router.replace({
          pathname: '/sucesso',
          params: {
            id: String(result.pedido.id),
            economia: String(totais.economia),
            ...(result.brindeEsgotado ? { brindeEsgotado: '1' } : {}),
          },
        });
      } else if ('couponErrorCode' in result) {
        setCheckoutCouponError(couponMessage(result.couponErrorCode));
      } else {
        setStaleError(true);
      }
    } catch {
      setNetworkError(true);
    } finally {
      setLoading(false);
    }
  }

  return (
    <KeyboardAvoidingView behavior="padding" style={{ flex: 1, backgroundColor: colors.bg }}>
      <Header title="Revisão do pedido" variant="scope" showAccount={false} onBack={() => goBack('/(tabs)/carrinho')} />

      <ScrollView contentContainerStyle={{ padding: 16, gap: 14 }}>
        {/* Itens */}
        <Card>
          {itens.map((l, i) => (
            <ReviewRow
              key={l.produto_id}
              product={l.product}
              qty={l.qty}
              pkgIndex={l.pkgIndex}
              detalhe={resumoDe(l.variacoes)} hexes={hexesDe(l.variacoes, l.product.variantes)}
              last={i === itens.length - 1 && !brinde.ganho}
            />
          ))}
          {brinde.ganho ? (
            <GiftRow
              testID="gift-row"
              product={brinde.ganho.product}
              size={52}
              qtyBadge={brinde.ganho.quantidade > 1 ? brinde.ganho.quantidade : undefined}
              last
            />
          ) : null}
        </Card>

        {/* Banners de erro */}
        {staleError ? (
          <View style={{ backgroundColor: colors.dangerSubtle, borderRadius: radius.card, padding: 14 }}>
            <Text size="sm" color={colors.danger}>
              Alguns itens foram atualizados. Revise os preços e confirme novamente.
            </Text>
          </View>
        ) : null}
        {networkError ? (
          <View style={{ backgroundColor: colors.dangerSubtle, borderRadius: radius.card, padding: 14 }}>
            <Text size="sm" color={colors.danger}>
              Não foi possível concluir. Verifique sua conexão e tente novamente.
            </Text>
          </View>
        ) : null}
        {checkoutCouponError ? (
          <View style={{ backgroundColor: colors.dangerSubtle, borderRadius: radius.card, padding: 14 }}>
            <Text size="sm" color={colors.danger}>
              {checkoutCouponError} Volte ao carrinho para trocar o cupom.
            </Text>
          </View>
        ) : null}

        {/* Dados de convidado */}
        {!isAuthenticated ? (
          <View style={{ gap: 12 }}>
            <FormField label="Nome completo">
              <Input placeholder="Seu nome" value={nome} onChangeText={setNome} />
            </FormField>
            <FormField label="Telefone / WhatsApp">
              <Input placeholder="(99) 99999-9999" keyboardType="phone-pad" value={telefone} onChangeText={(v) => setTelefone(maskTelefone(v))} />
            </FormField>
            <Pressable
              testID="optin-whatsapp"
              accessibilityRole="checkbox"
              accessibilityState={{ checked: optinWhatsapp }}
              onPress={() => setOptinWhatsapp((v) => !v)}
              style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}
            >
              <View
                style={{
                  width: 22,
                  height: 22,
                  borderRadius: 6,
                  borderWidth: 1.5,
                  borderColor: optinWhatsapp ? colors.primary : colors.borderStrong,
                  backgroundColor: optinWhatsapp ? colors.primary : colors.surface,
                  alignItems: 'center',
                  justifyContent: 'center',
                }}
              >
                {optinWhatsapp ? <Icon name="check" size={14} color={colors.surface} /> : null}
              </View>
              <Text size="sm" color={colors.fgMuted} style={{ flex: 1 }}>
                Quero receber novidades e promoções pelo WhatsApp
              </Text>
            </Pressable>
          </View>
        ) : null}

        {/* Resumo */}
        <Card>
          <SummaryRow label={`Subtotal · ${contarItens(totalItems)}`} value={`R$ ${brl(totais.subtotal)}`} />
          {totais.economia > 0 ? (
            <SummaryRow label="Economia" value={`−R$ ${brl(totais.economia)}`} accent />
          ) : null}
          {cupom && totais.desconto > 0 ? (
            <SummaryRow label={`Cupom ${cupom.codigo}`} value={`−R$ ${brl(totais.desconto)}`} accent />
          ) : null}
          <View style={{ height: 1, backgroundColor: colors.separator, marginHorizontal: 16 }} />
          <View style={{ flexDirection: 'row', alignItems: 'center', padding: 16 }}>
            <Text size="base" weight="bold" style={{ flex: 1 }}>
              Total
            </Text>
            <Text size="2xl" weight="extrabold" color={colors.primary}>
              R$ {brl(totais.total)}
            </Text>
          </View>
        </Card>
      </ScrollView>

      <View style={[{ backgroundColor: colors.surface, padding: 16, paddingBottom: 16 + footerInset }, shadows.up]}>
        {!guestReady ? (
          <Text size="sm" color={colors.fg} style={{ textAlign: 'center', marginBottom: 10 }}>
            {nome.trim().length === 0 && telefone.trim().length === 0
              ? 'Informe nome e telefone para confirmar.'
              : nome.trim().length === 0
                ? 'Informe seu nome para confirmar.'
                : 'Informe seu telefone para confirmar.'}
          </Text>
        ) : null}
        <Button
          label="Confirmar compra"
          block
          height={48}
          iconRight="chevRight"
          disabled={!guestReady}
          loading={loading}
          onPress={handleConfirm}
        />
      </View>
    </KeyboardAvoidingView>
  );
}

function Card({ children }: { children: React.ReactNode }) {
  return (
    <View style={[{ backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden' }, shadows.card]}>
      {children}
    </View>
  );
}

function SummaryRow({ label, value, accent }: { label: string; value: string; accent?: boolean }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 11, paddingHorizontal: 16 }}>
      <Text size="md" color={colors.fgMuted} style={{ flex: 1 }}>
        {label}
      </Text>
      <Text size="md" weight="semibold" color={accent ? colors.primary : colors.fg}>
        {value}
      </Text>
    </View>
  );
}
