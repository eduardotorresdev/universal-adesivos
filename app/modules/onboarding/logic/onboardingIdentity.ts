import type { OnboardingState } from '@/lib/onboardingStorage';

/** Identidade do onboarding: o Cliente logado (conta nova no app) ou o aparelho (convidado). */
export function onboardingIdentity(clienteId: number | null | undefined): string {
  return clienteId ? `cliente:${clienteId}` : 'device';
}

/**
 * Precisa de onboarding quando a identidade atual ainda não concluiu. Um Cliente que
 * loga num aparelho já onboardado como convidado vê de novo — é o primeiro acesso
 * **da conta** e o opt-in passa a valer no servidor.
 */
export function needsOnboarding(state: OnboardingState, clienteId: number | null | undefined): boolean {
  return !state.concluidos.includes(onboardingIdentity(clienteId));
}
