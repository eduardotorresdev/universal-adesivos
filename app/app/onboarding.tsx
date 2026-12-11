/**
 * Onboarding — primeiro acesso ao app (convidado) ou da conta no app (logado).
 * Passos: valor → tipos de produto de interesse → opt-in de WhatsApp.
 * Sempre pulável. O opt-in só acontece pelo botão explícito "Quero economizar no
 * WhatsApp" — pular ou "Agora não" concluem sem opt-in (LGPD/Meta: nunca presumido).
 */
import React, { useState } from 'react';
import { Image, Pressable, ScrollView, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors, radius } from '@/theme';
import { Button, Chip, Icon, IconName, Text, WhatsAppLogo } from '@/components/ui';
import { useTiposProduto } from '@/modules/catalog';
import { useConcluirOnboarding } from '@/modules/onboarding';
import { ativarNotificacoes } from '@/modules/notifications';
import { useAuth } from '@/providers/AuthProvider';

const STEPS = 3;
const WHATSAPP_GREEN = '#25D366';
const WHATSAPP_GREEN_DARK = '#128C7E';
const WHATSAPP_GREEN_SOFT = '#DCF8E6';

const WHATSAPP_BENEFICIOS: { icon: IconName; texto: string }[] = [
  { icon: 'percent', texto: 'Cupons exclusivos para quem está na lista' },
  { icon: 'sparkles', texto: 'Lançamentos antes de todo mundo' },
  { icon: 'package', texto: 'Aviso quando um produto volta ao estoque' },
  { icon: 'flame', texto: 'Promoções relâmpago com tempo limitado' },
];

const BENEFICIOS: { icon: IconName; titulo: string; texto: string }[] = [
  { icon: 'tag', titulo: 'Preço de fábrica', texto: 'Direto de quem produz, sem intermediário.' },
  { icon: 'gift', titulo: 'Brindes e cupons', texto: 'Pedidos maiores destravam brindes no carrinho.' },
  { icon: 'truck', titulo: 'Acompanhe tudo', texto: 'Status do pedido da produção à entrega, no app.' },
  { icon: 'repeat', titulo: 'Recompra rápida', texto: 'Favoritos e histórico para repetir o pedido em segundos.' },
];

function Dots({ step }: { step: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 6 }}>
      {Array.from({ length: STEPS }, (_, i) => (
        <View
          key={i}
          style={{
            height: 6,
            width: i === step ? 22 : 6,
            borderRadius: 3,
            backgroundColor: i <= step ? colors.primary : colors.border,
          }}
        />
      ))}
    </View>
  );
}

export default function OnboardingScreen() {
  const { cliente } = useAuth();
  // Do splash (cold start) não há tela por baixo; do gate das tabs, volta para elas.
  const { origem } = useLocalSearchParams<{ origem?: string }>();
  const { concluir, pending } = useConcluirOnboarding();
  const { tipos, isLoading: tiposLoading } = useTiposProduto();

  const [step, setStep] = useState(0);
  const [interesses, setInteresses] = useState<string[]>([]);

  async function finalizar(optin: boolean) {
    await concluir({ interesses, optinWhatsapp: optin });
    // Quem viu o onboarding até o fim já sabe o que vai receber — hora de pedir a
    // permissão de notificação (quem pulou só é perguntado no primeiro pedido).
    if (step === STEPS - 1) ativarNotificacoes();
    // Veio do splash: convidado segue para o login de primeiro acesso (com "Ir para o catálogo").
    if (origem === 'splash') router.replace(cliente ? '/(tabs)' : '/login?variant=first');
    else if (router.canGoBack()) router.back();
    else router.replace('/(tabs)');
  }

  const toggleInteresse = (slug: string) =>
    setInteresses((atual) => (atual.includes(slug) ? atual.filter((x) => x !== slug) : [...atual, slug]));

  const nome = cliente?.nome_curto ?? cliente?.nome?.split(' ')[0];
  const temWhatsapp = !!(cliente?.dados?.whatsapp || cliente?.dados?.telefone);

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.bg }}>
      <View
        style={{
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'space-between',
          paddingHorizontal: 24,
          paddingTop: 12,
          height: 48,
        }}
      >
        <Dots step={step} />
        {step < STEPS - 1 ? (
          <Pressable testID="onboarding-pular" onPress={() => finalizar(false)} hitSlop={12}>
            <Text size="md" weight="medium" color={colors.fgMuted}>
              Pular
            </Text>
          </Pressable>
        ) : null}
      </View>

      <ScrollView contentContainerStyle={{ padding: 24, gap: 20, flexGrow: 1 }}>
        {step === 0 ? (
          <>
            <Image
              source={require('../assets/logo.png')}
              style={{ width: 150, height: 52, resizeMode: 'contain' }}
            />
            <View style={{ gap: 6 }}>
              <Text size="2xl" weight="bold">
                {nome ? `Que bom ter você aqui, ${nome}!` : 'Bem-vindo à Universal Adesivos'}
              </Text>
              <Text size="base" color={colors.fgMuted}>
                Adesivos, etiquetas e embalagens direto da fábrica, na palma da mão.
              </Text>
            </View>
            <View style={{ gap: 12 }}>
              {BENEFICIOS.map((b) => (
                <View key={b.titulo} style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}>
                  <View
                    style={{
                      width: 44,
                      height: 44,
                      borderRadius: 12,
                      backgroundColor: colors.primarySoft,
                      alignItems: 'center',
                      justifyContent: 'center',
                    }}
                  >
                    <Icon name={b.icon} size={22} color={colors.primary} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text size="base" weight="bold">
                      {b.titulo}
                    </Text>
                    <Text size="sm" color={colors.fgMuted}>
                      {b.texto}
                    </Text>
                  </View>
                </View>
              ))}
            </View>
          </>
        ) : null}

        {step === 1 ? (
          <>
            <View style={{ gap: 6 }}>
              <Text size="2xl" weight="bold">
                O que te interessa?
              </Text>
              <Text size="base" color={colors.fgMuted}>
                Escolha quantos tipos de produto quiser — vamos priorizar novidades deles.
              </Text>
            </View>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
              {tipos.map((t) => (
                <Chip
                  key={t.slug}
                  label={t.label}
                  on={interesses.includes(t.slug)}
                  onPress={() => toggleInteresse(t.slug)}
                />
              ))}
              {tiposLoading ? (
                <Text size="sm" color={colors.fgMuted}>
                  Carregando…
                </Text>
              ) : null}
            </View>
          </>
        ) : null}

        {step === 2 ? (
          <>
            <View
              style={{
                width: 72,
                height: 72,
                borderRadius: 36,
                backgroundColor: WHATSAPP_GREEN,
                alignItems: 'center',
                justifyContent: 'center',
              }}
            >
              <WhatsAppLogo size={40} color={colors.surface} />
            </View>
            <View style={{ gap: 6 }}>
              <Text size="2xl" weight="bold">
                Economize mais com o seu WhatsApp
              </Text>
              <Text size="base" color={colors.fgMuted}>
                Sem spam — você pode cancelar quando quiser.
              </Text>
            </View>
            <View style={{ gap: 10 }}>
              {WHATSAPP_BENEFICIOS.map((b) => (
                <View
                  key={b.texto}
                  style={{
                    flexDirection: 'row',
                    alignItems: 'center',
                    gap: 12,
                    paddingVertical: 12,
                    paddingHorizontal: 14,
                    borderRadius: radius.card,
                    backgroundColor: colors.surface,
                  }}
                >
                  <View
                    style={{
                      width: 36,
                      height: 36,
                      borderRadius: 18,
                      backgroundColor: WHATSAPP_GREEN_SOFT,
                      alignItems: 'center',
                      justifyContent: 'center',
                    }}
                  >
                    <Icon name={b.icon} size={18} color={WHATSAPP_GREEN_DARK} />
                  </View>
                  <Text size="md" weight="medium" style={{ flex: 1 }}>
                    {b.texto}
                  </Text>
                </View>
              ))}
            </View>
            {cliente ? (
              <Text size="sm" color={colors.fgMuted}>
                {temWhatsapp
                  ? 'Usaremos o WhatsApp cadastrado na sua conta.'
                  : 'Cadastre seu WhatsApp em Minha conta para começar a receber.'}
              </Text>
            ) : null}
          </>
        ) : null}
      </ScrollView>

      <View style={{ padding: 24, paddingTop: 8 }}>
        {step < STEPS - 1 ? (
          <Button
            testID="onboarding-continuar"
            label={step === 0 ? 'Começar' : 'Continuar'}
            iconRight="chevRight"
            block
            onPress={() => setStep((s) => s + 1)}
          />
        ) : (
          <View style={{ gap: 4 }}>
            <Pressable
              testID="onboarding-optin-whatsapp"
              accessibilityRole="button"
              disabled={pending}
              onPress={() => finalizar(true)}
              style={({ pressed }) => ({
                height: 52,
                borderRadius: radius.btn,
                flexDirection: 'row',
                alignItems: 'center',
                justifyContent: 'center',
                gap: 10,
                backgroundColor: WHATSAPP_GREEN,
                opacity: pending ? 0.6 : pressed ? 0.85 : 1,
              })}
            >
              <WhatsAppLogo size={22} color={colors.surface} />
              <Text size="base" weight="bold" color={colors.surface}>
                {pending ? 'Salvando…' : 'Quero economizar no WhatsApp'}
              </Text>
            </Pressable>
            <Pressable
              testID="onboarding-agora-nao"
              accessibilityRole="button"
              disabled={pending}
              onPress={() => finalizar(false)}
              style={{ height: 44, alignItems: 'center', justifyContent: 'center' }}
            >
              <Text size="md" weight="medium" color={colors.fgMuted}>
                Agora não
              </Text>
            </Pressable>
          </View>
        )}
      </View>
    </SafeAreaView>
  );
}
