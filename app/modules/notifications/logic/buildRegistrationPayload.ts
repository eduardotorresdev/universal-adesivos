/**
 * Regra pura: monta o corpo do registro do device token a partir do token do
 * Expo e da plataforma do SO. Devolve `null` quando não há o que registrar —
 * token vazio ou plataforma não suportada (ex.: `web`) — para o orquestrador
 * abortar sem chamar o backend. Determinística e testável sem render.
 */
import type { DevicePlataforma, DeviceTokenPayload } from '@/modules/notifications/types';

const SUPPORTED: readonly DevicePlataforma[] = ['ios', 'android'];

export function buildRegistrationPayload(
  token: string | null | undefined,
  platform: string,
): DeviceTokenPayload | null {
  const trimmed = token?.trim();
  if (!trimmed) return null;
  if (!SUPPORTED.includes(platform as DevicePlataforma)) return null;

  return { token: trimmed, plataforma: platform as DevicePlataforma };
}
