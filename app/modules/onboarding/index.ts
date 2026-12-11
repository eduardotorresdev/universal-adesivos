/** API pública do módulo onboarding (primeiro acesso ao app / da conta no app). */
export {
  useNeedsOnboarding,
  useConcluirOnboarding,
  useOptinWhatsappPreferido,
  concluirOnboarding,
} from '@/modules/onboarding/logic/useOnboarding';
export { needsOnboarding, onboardingIdentity } from '@/modules/onboarding/logic/onboardingIdentity';
export type { OnboardingPreferencias } from '@/lib/onboardingStorage';
