/** Splash — abre o app e, após hidratar a sessão, vai p/ onboarding (1º acesso), tabs (logado) ou login. */
import React, { useEffect } from 'react';
import { router } from 'expo-router';
import { useIsFocused } from '@react-navigation/native';
import { Splash } from '@/components/ui';
import { useNeedsOnboarding } from '@/modules/onboarding';
import { useAuth } from '@/providers/AuthProvider';
import { useEstados } from '@/hooks/useLocations';

export default function SplashScreen() {
  const { status, isAuthenticated } = useAuth();
  const needsOnboarding = useNeedsOnboarding();
  // Deep link (ex.: /produto/123) monta o splash por baixo (initialRouteName); sem esta
  // guarda o replace abaixo sequestraria a rota pedida. Só decide quando é a tela atual.
  const isFocused = useIsFocused();
  // Durante o splash: a 1ª resposta da API traz o X-Preco-Visivel (o login já sabe se mostra "Cadastre a
  // sua loja"), e os estados ficam em cache para o cadastro.
  useEstados();

  useEffect(() => {
    // Aguarda a hidratação da sessão para decidir o destino (cold start logado → tabs).
    if (!isFocused || status === 'loading' || needsOnboarding === null) return;

    const t = setTimeout(() => {
      // Primeiro acesso ao app vai direto ao onboarding (convidado ou logado).
      if (needsOnboarding) router.replace('/onboarding?origem=splash');
      else router.replace(isAuthenticated ? '/(tabs)' : '/login');
    }, 1600);

    return () => clearTimeout(t);
  }, [isFocused, status, isAuthenticated, needsOnboarding]);

  return <Splash />;
}
