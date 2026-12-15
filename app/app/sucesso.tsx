/** Sucesso da compra — confirmação + economia + número do pedido. */
import React, { useCallback, useEffect, useState } from 'react';
import { Image, View } from 'react-native';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { irParaAba } from '@/lib/navigation';
import { setStatusBarStyle } from 'expo-status-bar';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors } from '@/theme';
import { Text, Button, Icon, SuccessCheck, Toast } from '@/components/ui';
import { useAuth } from '@/providers/AuthProvider';
import { AVISO_BRINDE_ESGOTADO } from '@/modules/checkout';
import { ativarNotificacoes } from '@/modules/notifications';
import { brl } from '@/mocks';

export default function SucessoScreen() {
  const { id, economia: economiaParam, brindeEsgotado } = useLocalSearchParams<{
    id: string;
    economia: string;
    brindeEsgotado?: string;
  }>();
  // Só o sinal vem da rota; o texto é fixo (deep link não injeta texto aqui).
  const [aviso, setAviso] = useState<string | null>(brindeEsgotado === '1' ? AVISO_BRINDE_ESGOTADO : null);
  const { isAuthenticated } = useAuth();
  const economia = parseFloat(economiaParam ?? '0') || 0;

  // Header escuro (secondary) → status bar clara em foco; restaura a escura ao sair (#108).
  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );

  // Gatilho com valor para a permissão de notificação: acompanhar este pedido.
  useEffect(() => {
    ativarNotificacoes();
  }, []);

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <View style={{ backgroundColor: colors.secondary, alignItems: 'center', paddingTop: 56, paddingBottom: 14 }}>
        <Image source={require('../assets/logo.png')} style={{ width: 130, height: 40, resizeMode: 'contain' }} />
      </View>

      <SafeAreaView style={{ flex: 1 }} edges={['bottom']}>
        <View style={{ flex: 1, alignItems: 'center', paddingHorizontal: 26, paddingTop: 40 }}>
          <SuccessCheck />
          <Text size="3xl" weight="bold" style={{ textAlign: 'center' }}>
            Obrigado pela compra!
          </Text>
          <Text size="base" color={colors.fgMuted} style={{ textAlign: 'center', marginTop: 8 }}>
            Recebemos seu pedido e já estamos preparando tudo para você.
          </Text>

          {/* Economia */}
          {economia > 0 ? (
            <View
              style={{
                flexDirection: 'row',
                alignItems: 'center',
                gap: 10,
                backgroundColor: colors.successSubtle,
                borderRadius: 12,
                padding: 14,
                marginTop: 24,
                width: '100%',
              }}
            >
              <Icon name="banknote" size={22} color={colors.success} />
              <Text size="sm" weight="medium" color={colors.successStrong} style={{ flex: 1 }}>
                Você economizou nesta compra
              </Text>
              <Text size="base" weight="bold" color={colors.successStrong}>
                R$ {brl(economia)}
              </Text>
            </View>
          ) : null}

          {/* Número do pedido */}
          <View style={{ alignItems: 'center', marginTop: 24 }}>
            <Text size="sm" color={colors.fgMuted}>
              Número do pedido
            </Text>
            <Text size="lg" weight="bold" style={{ marginTop: 2 }}>
              #{id}
            </Text>
          </View>

          <View style={{ flex: 1 }} />

          <View style={{ width: '100%', gap: 10, paddingBottom: 16 }}>
            {isAuthenticated ? (
              <Button
                label="Ir para meu pedido"
                block
                height={48}
                iconRight="chevRight"
                onPress={() => router.replace(`/pedido/${id}`)}
              />
            ) : null}
            <Button label="Voltar para o catálogo" variant="ghost" block height={48} onPress={() => irParaAba('/(tabs)')} />
          </View>
        </View>
      </SafeAreaView>
      <Toast message={aviso} onHide={() => setAviso(null)} duration={8000} />
    </View>
  );
}
