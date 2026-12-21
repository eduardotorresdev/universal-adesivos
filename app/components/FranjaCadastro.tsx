/** Franja de cadastro (cadastro com aprovação antes do preço): link fixo abaixo do header, só para
 *  visitante com a trava ligada. Quem já entrou (pendente) não vê: a resposta chega por e-mail. */
import React from 'react';
import { Pressable } from 'react-native';
import { router } from 'expo-router';
import { colors } from '@/theme';
import { usePrecoVisivel } from '@/lib/precoVisivel';
import { useAuth } from '@/providers/AuthProvider';
import { Icon, Text } from '@/components/ui';

const TEXTO = 'Quero me cadastrar para receber promoções';

/** Visitante com a trava ligada (o header da API disse que o preço não sai). */
export function useMostraFranja() {
  const precoVisivel = usePrecoVisivel();
  const { status } = useAuth();
  return !precoVisivel && status === 'guest';
}

export function FranjaCadastro() {
  if (!useMostraFranja()) return null;

  return (
    <Pressable
      testID="franja-cadastro"
      accessibilityRole="link"
      accessibilityLabel={TEXTO}
      accessibilityHint="Abre o cadastro da loja"
      onPress={() => router.push('/cadastro')}
      style={{
        minHeight: 44,
        flexDirection: 'row',
        alignItems: 'center',
        gap: 8,
        paddingHorizontal: 16,
        paddingVertical: 10,
        backgroundColor: colors.surfaceInverse,
        borderBottomWidth: 2,
        borderBottomColor: colors.primary,
      }}
    >
      <Text size="md" weight="bold" color={colors.fgOnInverse} style={{ flex: 1 }}>
        {TEXTO}
      </Text>
      <Icon name="chevRight" size={18} color={colors.primary} />
    </Pressable>
  );
}
