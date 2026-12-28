/**
 * API pública do módulo notifications — exporta só a logic (services são
 * internos). Registro do device token do canal "notificação no app" (ADR 0017).
 */
export { OfertasSwitch } from '@/modules/notifications/components/OfertasSwitch';
export { useRegisterDeviceToken } from '@/modules/notifications/logic/useRegisterDeviceToken';
export { registerForPushNotifications, ativarNotificacoes } from '@/modules/notifications/logic/registerForPushNotifications';
export { buildRegistrationPayload } from '@/modules/notifications/logic/buildRegistrationPayload';
export type { DeviceTokenPayload, DevicePlataforma } from '@/modules/notifications/types';
