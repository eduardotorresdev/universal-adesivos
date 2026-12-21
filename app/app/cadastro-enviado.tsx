/** Cadastro enviado: sem estado "em análise"; a resposta vai por e-mail (1 dia útil). Até lá, logado,
 *  o lojista vê o catálogo sem preço e sem a franja. */
import React from 'react';
import { View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors } from '@/theme';
import { Button, Icon, Text } from '@/components/ui';

export default function CadastroEnviadoScreen() {
  const { nome, email } = useLocalSearchParams<{ nome?: string; email?: string }>();

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.bg }}>
      <View style={{ flex: 1, padding: 24, justifyContent: 'center', gap: 16 }}>
        <View style={{ alignSelf: 'center', width: 88, height: 88, borderRadius: 44, backgroundColor: colors.infoSubtle, alignItems: 'center', justifyContent: 'center' }}>
          <Icon name="mail" size={40} color={colors.infoStrong} />
        </View>
        <Text testID="cadastro-enviado" size="2xl" weight="bold" style={{ textAlign: 'center' }} accessibilityRole="header">
          Cadastro enviado!
        </Text>
        <Text size="base" color={colors.fgMuted} style={{ textAlign: 'center' }}>
          Obrigado{nome ? `, ${nome}` : ''}. Em até <Text size="base" weight="bold" color={colors.fgMuted}>1 dia útil</Text> você recebe a
          resposta no e-mail <Text size="base" weight="bold" color={colors.fgMuted}>{email}</Text>.
        </Text>
        <Button testID="cadastro-ver-catalogo" label="Ver o catálogo" block height={48} onPress={() => router.replace('/(tabs)')} />
      </View>
    </SafeAreaView>
  );
}
