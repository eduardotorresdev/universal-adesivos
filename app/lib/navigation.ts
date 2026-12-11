import { router } from 'expo-router';

/**
 * Volta garantida: sem histórico para popar (tela aberta por deep link / cold start),
 * `router.back()` não faz nada — então substitui pela tela-mãe (`fallback`).
 */
export function goBack(fallback: string = '/(tabs)') {
  if (router.canGoBack()) router.back();
  else router.replace(fallback as never);
}
