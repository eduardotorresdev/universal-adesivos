/**
 * Orquestração do registro do device token (o que roda no launch e no login).
 * O wrapper de notificação (`services/pushNotifications`) e o service de backend
 * (`services/deviceTokens`) são mockados — jest nunca carrega o módulo nativo
 * expo-notifications nem bate na API.
 */
import { registerForPushNotifications } from '@/modules/notifications/logic/registerForPushNotifications';

const mockRequestPermission = jest.fn();
const mockGetExpoPushToken = jest.fn();
const mockRegisterDeviceToken = jest.fn();

jest.mock('@/modules/notifications/services/pushNotifications', () => ({
  requestPermission: (prompt: boolean) => mockRequestPermission(prompt),
  getExpoPushToken: () => mockGetExpoPushToken(),
}));

jest.mock('@/modules/notifications/services/deviceTokens', () => ({
  registerDeviceToken: (payload: unknown) => mockRegisterDeviceToken(payload),
}));

// Platform.OS = 'ios' sob jest-expo por padrão.

beforeEach(() => {
  mockRequestPermission.mockReset();
  mockGetExpoPushToken.mockReset();
  mockRegisterDeviceToken.mockReset().mockResolvedValue(undefined);
});

it('registra o device token no backend quando a permissão é concedida (fluxo do login)', async () => {
  mockRequestPermission.mockResolvedValue(true);
  mockGetExpoPushToken.mockResolvedValue('ExponentPushToken[logado]');

  const token = await registerForPushNotifications();

  expect(mockRegisterDeviceToken).toHaveBeenCalledTimes(1);
  expect(mockRegisterDeviceToken).toHaveBeenCalledWith({
    token: 'ExponentPushToken[logado]',
    plataforma: 'ios',
  });
  expect(token).toBe('ExponentPushToken[logado]');
});

it('NÃO registra quando a permissão é negada', async () => {
  mockRequestPermission.mockResolvedValue(false);

  const token = await registerForPushNotifications();

  expect(mockGetExpoPushToken).not.toHaveBeenCalled();
  expect(mockRegisterDeviceToken).not.toHaveBeenCalled();
  expect(token).toBeNull();
});

it('NÃO registra quando o token do Expo vem vazio', async () => {
  mockRequestPermission.mockResolvedValue(true);
  mockGetExpoPushToken.mockResolvedValue(null);

  const token = await registerForPushNotifications();

  expect(mockRegisterDeviceToken).not.toHaveBeenCalled();
  expect(token).toBeNull();
});

it('pede a permissão por padrão e só consulta com prompt: false (launch/login)', async () => {
  mockRequestPermission.mockResolvedValue(false);

  await registerForPushNotifications();
  expect(mockRequestPermission).toHaveBeenLastCalledWith(true);

  await registerForPushNotifications({ prompt: false });
  expect(mockRequestPermission).toHaveBeenLastCalledWith(false);
});

it('manda o aceite de ofertas só quando o interruptor é usado', async () => {
  mockRequestPermission.mockResolvedValue(true);
  mockGetExpoPushToken.mockResolvedValue('ExponentPushToken[of]');

  await registerForPushNotifications({ prompt: false, ofertas: false });

  expect(mockRegisterDeviceToken).toHaveBeenCalledWith({ token: 'ExponentPushToken[of]', plataforma: 'ios', ofertas: false });
});
