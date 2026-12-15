import { router } from 'expo-router';

/**
 * Volta garantida: sem histórico para popar (tela aberta por deep link / cold start),
 * `router.back()` não faz nada — então substitui pela tela-mãe (`fallback`).
 */
export function goBack(fallback: string = '/(tabs)') {
  if (router.canGoBack()) router.back();
  else router.replace(fallback as never);
}

/**
 * Vai a uma aba voltando ao navegador de abas que já existe na pilha (`dismissTo` = POP_TO), em vez de empilhar
 * outro: `router.push('/(tabs)/…')` criava um segundo Tabs, e o Início dele nascia zerado (sem tipo, marca, modelo,
 * ano, filtros nem rolagem). Sem abas na pilha (deep link), abre a aba no lugar da tela atual.
 */
export function irParaAba(href: Parameters<typeof router.dismissTo>[0]) {
  router.dismissTo(href);
}
