/** Cartão "Ofertas por notificação" da Minha conta (com e sem login). */
import React from 'react';
import { Linking, Pressable, Switch, View } from 'react-native';

import { Text } from '@/components/ui';
import { useOfertas } from '@/modules/notifications/logic/useOfertas';
import { colors, radius, shadows } from '@/theme';

export function OfertasSwitch() {
  const { ligado, salvando, erro, alternar } = useOfertas();

  return (
    <View style={[{ backgroundColor: colors.surface, borderRadius: radius.card, paddingVertical: 12, paddingHorizontal: 16, gap: 8 }, shadows.card]}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <View style={{ flex: 1, gap: 2 }}>
          <Text size="base" weight="semibold">
            Ofertas por notificação
          </Text>
          <Text size="sm" color={colors.fgMuted}>
            Cupons, promoções e novidades no seu celular. Avisos sobre sua conta continuam chegando.
          </Text>
        </View>
        <Switch
          testID="conta-ofertas"
          accessibilityLabel="Ofertas por notificação"
          value={ligado}
          disabled={salvando}
          onValueChange={alternar}
          trackColor={{ false: colors.borderStrong, true: colors.primary }}
          thumbColor="#fff"
          // Só existe no react-native-web (capturas de tela): sem isso o botão ligado sai verde-água.
          {...{ activeThumbColor: '#fff' }}
        />
      </View>
      {erro === 'permissao' ? (
        <Pressable accessibilityRole="button" onPress={() => Linking.openSettings()}>
          <Text size="sm" weight="semibold" color={colors.primary}>
            As notificações estão desativadas. Abrir os ajustes do aparelho
          </Text>
        </Pressable>
      ) : null}
      {erro === 'conta' ? (
        <Text size="sm" color={colors.fgMuted}>
          A conta usada neste aparelho desligou as ofertas. Entre nela para ligar.
        </Text>
      ) : null}
      {erro === 'falha' ? (
        <Text size="sm" color={colors.danger}>
          Não foi possível salvar. Tente de novo.
        </Text>
      ) : null}
    </View>
  );
}
