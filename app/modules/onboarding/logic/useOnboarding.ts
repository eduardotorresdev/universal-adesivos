/**
 * Orquestra o onboarding: lê o estado local, decide se a identidade atual precisa
 * vê-lo e conclui gravando preferências + opt-in local **e** no servidor
 * (`POST /api/preferencias`, que também registra o Consentimento do Cliente logado).
 * Se a API falhar, o payload fica `pendente` e é reenviado no próximo boot. O opt-in
 * do convidado também pré-marca o checkbox do checkout.
 */
import { useCallback, useEffect, useState } from 'react';

import {
  OnboardingPreferencias,
  OnboardingState,
  readOnboarding,
  writeOnboarding,
} from '@/lib/onboardingStorage';
import { needsOnboarding, onboardingIdentity } from '@/modules/onboarding/logic/onboardingIdentity';
import { getDeviceId } from '@/lib/deviceId';
import { enviarPreferencias, PreferenciasPayload } from '@/modules/onboarding/services/preferencias';
import { useAuth } from '@/providers/AuthProvider';

// Cache em memória + assinantes: o gate das tabs e a tela de onboarding enxergam a
// conclusão na hora, sem reler o storage (senão o gate re-abriria o onboarding).
let cache: OnboardingState | null = null;
const listeners = new Set<(s: OnboardingState) => void>();

function publish(s: OnboardingState) {
  cache = s;
  listeners.forEach((l) => l(s));
}

export function useOnboardingState() {
  const [state, setState] = useState<OnboardingState | null>(cache);

  useEffect(() => {
    listeners.add(setState);
    if (cache === null) readOnboarding().then(publish).then(reenviarPendente);
    return () => {
      listeners.delete(setState);
    };
  }, []);

  return state;
}

/** `true` quando a identidade atual (Cliente ou aparelho) ainda não viu o onboarding. */
export function useNeedsOnboarding(): boolean | null {
  const { cliente, status } = useAuth();
  const state = useOnboardingState();
  if (status === 'loading' || state === null) return null;
  return needsOnboarding(state, cliente?.id);
}

export async function concluirOnboarding(
  clienteId: number | null | undefined,
  preferencias: OnboardingPreferencias,
): Promise<void> {
  const atual = cache ?? (await readOnboarding());
  const id = onboardingIdentity(clienteId);

  const payload: PreferenciasPayload = {
    dispositivo_id: await getDeviceId(),
    interesses: preferencias.interesses,
    optin_whatsapp: preferencias.optinWhatsapp,
    origem: 'onboarding',
  };
  // Falha de rede não pode prender o usuário no onboarding: guarda e reenvia depois.
  const enviado = await enviarPreferencias(payload).then(
    () => true,
    () => false,
  );

  const next: OnboardingState = {
    concluidos: atual.concluidos.includes(id) ? atual.concluidos : [...atual.concluidos, id],
    preferencias,
    ...(enviado ? {} : { pendente: payload }),
  };
  await writeOnboarding(next);
  publish(next);
}

async function reenviarPendente() {
  const pendente = cache?.pendente as PreferenciasPayload | undefined;
  if (!cache || !pendente) return;
  try {
    await enviarPreferencias(pendente);
    const { pendente: _enviado, ...rest } = cache;
    await writeOnboarding(rest);
    publish(rest);
  } catch {
    // Continua pendente; tenta no próximo boot.
  }
}

export function useConcluirOnboarding() {
  const { cliente } = useAuth();
  const [pending, setPending] = useState(false);

  const concluir = useCallback(
    async (preferencias: OnboardingPreferencias) => {
      setPending(true);
      try {
        await concluirOnboarding(cliente?.id, preferencias);
      } finally {
        setPending(false);
      }
    },
    [cliente?.id],
  );

  return { concluir, pending, isAuthenticated: !!cliente };
}

/** Opt-in de WhatsApp dado no onboarding — pré-marca o checkbox do checkout. */
export function useOptinWhatsappPreferido(): boolean {
  const state = useOnboardingState();
  return state?.preferencias?.optinWhatsapp ?? false;
}
