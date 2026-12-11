/**
 * Componente headless que dispara o registro do device token (launch + login).
 * Sem UI — só monta o hook. Precisa ficar **dentro** do AuthProvider (o hook lê
 * o status da sessão) e do QueryProvider (o service usa o client axios).
 */
import { useRegisterDeviceToken } from '@/modules/notifications';

export function PushNotificationsRegistrar() {
  useRegisterDeviceToken();
  return null;
}
