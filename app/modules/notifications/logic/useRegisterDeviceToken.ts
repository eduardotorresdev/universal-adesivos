/**
 * Hook que re-sincroniza o device token no launch (após a sessão hidratar) e a
 * cada mudança de autenticação (login/logout) — só se a permissão já foi
 * concedida; nunca abre o diálogo do SO (ver `ativarNotificacoes`). No login o
 * mesmo token é re-postado — agora com Bearer — e o backend o reassocia ao
 * Cliente sem duplicar (ADR 0017). Guarda o último token registrado para
 * observabilidade; o backend é idempotente, então re-postar é barato.
 */
import { useEffect, useRef } from 'react';

import { registerForPushNotifications } from '@/modules/notifications/logic/registerForPushNotifications';
import { useAuth } from '@/providers/AuthProvider';

export function useRegisterDeviceToken(): void {
  const { status, isAuthenticated } = useAuth();
  const lastToken = useRef<string | null>(null);

  useEffect(() => {
    // Espera a hidratação da sessão (evita registrar antes de saber se há Bearer).
    if (status === 'loading') return;

    let active = true;

    registerForPushNotifications({ prompt: false })
      .then((token) => {
        if (active && token) lastToken.current = token;
      })
      .catch((error) => {
        console.log('[notifications] falha ao registrar device token', error);
      });

    return () => {
      active = false;
    };
    // Re-roda no boot (status sai de 'loading') e no login/logout (isAuthenticated).
  }, [status, isAuthenticated]);
}
