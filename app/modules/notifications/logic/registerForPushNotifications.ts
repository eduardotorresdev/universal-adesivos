/**
 * Orquestra o registro do device token: pede permissão → obtém o Expo push
 * token → monta o payload (regra pura) → registra no backend. Compõe o wrapper
 * de notificação (`services/pushNotifications`) e o service de backend
 * (`services/deviceTokens`).
 *
 * Loga cada etapa para tornar o fluxo observável no simulador (validação HITL da
 * permissão + registro + POST). Sem permissão, NÃO registra e devolve `null`.
 *
 * `prompt: false` (launch/login) só re-sincroniza quem já concedeu — o diálogo do
 * SO sai apenas de gatilhos com contexto (fim do onboarding, pedido concluído):
 * pedido sem contexto na primeira abertura é negado e o Android bloqueia após 2.
 */
import { Platform } from 'react-native';

import { buildRegistrationPayload } from '@/modules/notifications/logic/buildRegistrationPayload';
import { registerDeviceToken } from '@/modules/notifications/services/deviceTokens';
import { getExpoPushToken, requestPermission } from '@/modules/notifications/services/pushNotifications';

/** Devolve o token registrado, ou `null` se não registrou. */
export async function registerForPushNotifications({
  prompt = true,
  ofertas,
}: { prompt?: boolean; ofertas?: boolean } = {}): Promise<string | null> {
  const granted = await requestPermission(prompt);
  if (!granted) {
    console.log('[notifications] permissão negada — device token não registrado');
    return null;
  }

  const token = await getExpoPushToken();
  const payload = buildRegistrationPayload(token, Platform.OS);
  if (!payload) {
    console.log('[notifications] sem token/plataforma suportada — nada a registrar');
    return null;
  }

  await registerDeviceToken(ofertas === undefined ? payload : { ...payload, ofertas });
  console.log(
    `[notifications] device token registrado (${payload.plataforma}) via POST /api/dispositivos/tokens: ${payload.token}`,
  );

  return payload.token;
}

/** Gatilho com contexto: pede a permissão e registra. Nunca lança (fire-and-forget). */
export function ativarNotificacoes(): void {
  registerForPushNotifications({ prompt: true }).catch((error) => {
    console.log('[notifications] falha ao registrar device token', error);
  });
}
