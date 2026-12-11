/**
 * Wrapper fino sobre `expo-notifications` — a fonte da permissão e do token do
 * aparelho. Isolar aqui deixa o orquestrador (logic) testável mockando só este
 * módulo, sem carregar o módulo nativo sob jest.
 */
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';

/**
 * Permissão de notificação. Com `prompt`, pede ao SO se ainda não concedida;
 * sem, só consulta (nunca abre o diálogo). Devolve `true` só quando concedida —
 * o alcance do canal "notificação no app" é ter permissão + token (ADR 0017).
 */
export async function requestPermission(prompt = true): Promise<boolean> {
  const current = await Notifications.getPermissionsAsync();
  let status = current.status;

  if (status !== 'granted' && prompt) {
    const requested = await Notifications.requestPermissionsAsync();
    status = requested.status;
  }

  return status === 'granted';
}

/** Obtém o Expo push token do aparelho, ou `null` se indisponível. */
export async function getExpoPushToken(): Promise<string | null> {
  const projectId =
    (Constants.expoConfig?.extra as { eas?: { projectId?: string } } | undefined)?.eas?.projectId ??
    (Constants as { easConfig?: { projectId?: string } }).easConfig?.projectId;

  const result = await Notifications.getExpoPushTokenAsync(
    projectId ? { projectId } : undefined,
  );

  return result?.data ?? null;
}
