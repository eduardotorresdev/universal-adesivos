/** Atendimento — canais de contato reais (API) com deep links (+ skeleton/empty). */
import React, { useCallback } from 'react';
import { Alert, Linking, ScrollView, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { setStatusBarStyle } from 'expo-status-bar';
import { colors, radius, shadows } from '@/theme';
import { Header, Text, ChannelRow, Skeleton } from '@/components/ui';
import { hapticLight } from '@/components/ui';
import { IconName } from '@/components/ui/icons';
import { CanalAtendimento, canalUrl, useCanaisAtendimento } from '@/modules/atendimento';
import { goBack } from '@/lib/navigation';
import { useAuth } from '@/providers/AuthProvider';

const ICON_BY_TIPO: Record<CanalAtendimento['tipo'], IconName> = {
  whatsapp: 'messageCircle',
  telefone: 'phone',
  email: 'mail',
};

async function abrirCanal(canal: CanalAtendimento) {
  const url = canalUrl(canal);
  if (!url) return;

  hapticLight();
  try {
    await Linking.openURL(url);
  } catch {
    Alert.alert('Não foi possível abrir', `Tente entrar em contato por: ${canal.valor}`);
  }
}

export default function AtendimentoScreen() {
  const insets = useSafeAreaInsets();
  const { data: canais, isLoading } = useCanaisAtendimento();
  const { status, isAuthenticated } = useAuth();

  // Header escuro (scope) → status bar com elementos claros enquanto a tela está
  // em foco; restaura o padrão escuro ao sair (mesmo padrão de pedido/[id].tsx).
  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );

  const whatsapp = canais?.find((c) => c.tipo === 'whatsapp');
  const outros = canais?.filter((c) => c.tipo !== 'whatsapp') ?? [];
  const vazio = !isLoading && (canais?.length ?? 0) === 0;

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Header title="Atendimento" variant="scope" showAccount={false} onBack={() => goBack()} />

      <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 16 + insets.bottom, gap: 16 }}>
        <View style={{ gap: 4 }}>
          <Text size="xl" weight="bold">
            Como podemos ajudar?
          </Text>
          <Text size="base" color={colors.fgMuted}>
            Tem alguma dúvida ou sugestão? Fale com a gente por um destes canais.
          </Text>
        </View>

        {isLoading ? (
          <View style={{ gap: 12 }}>
            <Skeleton width="100%" height={72} radius={12} />
            <Skeleton width="100%" height={120} radius={12} />
          </View>
        ) : vazio ? (
          <Text testID="atendimento-vazio" size="base" color={colors.fgMuted}>
            Nenhum canal de atendimento disponível no momento.
          </Text>
        ) : (
          <>
            {/* WhatsApp (canal primário) */}
            {whatsapp ? (
              <View style={[{ backgroundColor: colors.successSubtle, borderRadius: radius.card, overflow: 'hidden' }, shadows.card]}>
                <ChannelRow
                  icon={ICON_BY_TIPO[whatsapp.tipo]}
                  tileBg={colors.success}
                  label={whatsapp.label}
                  value={whatsapp.valor}
                  badge={whatsapp.badge ?? undefined}
                  onPress={() => abrirCanal(whatsapp)}
                  last
                />
              </View>
            ) : null}

            {/* Demais canais (telefone, e-mail) */}
            {outros.length > 0 ? (
              <View style={[{ backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden' }, shadows.card]}>
                {outros.map((canal, i) => (
                  <ChannelRow
                    key={canal.tipo}
                    icon={ICON_BY_TIPO[canal.tipo]}
                    tileBg={colors.surfaceMuted}
                    tileColor={colors.fg}
                    label={canal.label}
                    value={canal.valor}
                    badge={canal.badge ?? undefined}
                    onPress={() => abrirCanal(canal)}
                    last={i === outros.length - 1}
                  />
                ))}
              </View>
            ) : null}
          </>
        )}

        {/* Sem login não há menu de conta: é por aqui que o visitante chega às ofertas e aos links legais. */}
        {status !== 'loading' && !isAuthenticated ? (
          <View style={[{ backgroundColor: colors.surface, borderRadius: radius.card, overflow: 'hidden' }, shadows.card]}>
            <ChannelRow
              icon="user"
              tileBg={colors.surfaceMuted}
              tileColor={colors.fg}
              label="Minha conta"
              value="Ofertas por notificação e privacidade"
              onPress={() => router.push('/conta/minha-conta')}
              last
            />
          </View>
        ) : null}
      </ScrollView>
    </View>
  );
}
