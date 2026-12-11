/**
 * Estado local do onboarding (dual-platform web localStorage / native AsyncStorage,
 * mesmo padrão de `lib/favoritesStorage`). Guarda **quem** já viu o onboarding —
 * `device` (primeiro acesso ao app como convidado) e os ids de Clientes (primeiro
 * acesso da conta no app) — e as preferências coletadas. Não é limpo no logout:
 * o aparelho continua "já onboardado".
 */
import AsyncStorage from '@react-native-async-storage/async-storage';
import { Platform } from 'react-native';

const ONBOARDING_KEY = 'ua:onboarding';

export type OnboardingPreferencias = {
  /** Slugs do filtro "Tipo de produto" (adesivos, capas…). */
  interesses: string[];
  optinWhatsapp: boolean;
};

export type OnboardingState = {
  /** Identidades que já concluíram: `'device'` ou `'cliente:<id>'`. */
  concluidos: string[];
  preferencias: OnboardingPreferencias | null;
  /** Payload ainda não aceito pela API (offline etc.) — reenviado no próximo boot. */
  pendente?: unknown;
};

const EMPTY: OnboardingState = { concluidos: [], preferencias: null };

function isState(x: unknown): x is OnboardingState {
  return (
    typeof x === 'object' &&
    x !== null &&
    Array.isArray((x as OnboardingState).concluidos)
  );
}

export async function readOnboarding(): Promise<OnboardingState> {
  try {
    const raw =
      Platform.OS === 'web' && typeof window !== 'undefined'
        ? window.localStorage.getItem(ONBOARDING_KEY)
        : await AsyncStorage.getItem(ONBOARDING_KEY);
    if (!raw) return EMPTY;
    const parsed: unknown = JSON.parse(raw);
    return isState(parsed) ? { concluidos: parsed.concluidos, preferencias: parsed.preferencias ?? null, pendente: parsed.pendente } : EMPTY;
  } catch {
    return EMPTY;
  }
}

export async function writeOnboarding(state: OnboardingState): Promise<void> {
  const raw = JSON.stringify(state);
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.setItem(ONBOARDING_KEY, raw);
    return;
  }
  await AsyncStorage.setItem(ONBOARDING_KEY, raw);
}
