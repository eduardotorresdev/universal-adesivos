/**
 * Service do device token — registra o aparelho no backend. Delega ao client
 * axios compartilhado (`@/services/api`), que injeta o Bearer token quando há
 * sessão; sem sessão o POST vai anônimo (auth opcional no endpoint):
 *
 *   POST /api/dispositivos/tokens {token, plataforma}  → upsert idempotente por token
 *
 * Registrado pré-login (usuario_id null) e re-postado autenticado reassocia ao
 * Cliente, sem duplicar (ADR 0017). Trocar a fonte é trocar só este arquivo.
 */
import type { DeviceTokenPayload } from '@/modules/notifications/types';
import { api } from '@/services/api';

export async function registerDeviceToken(payload: DeviceTokenPayload): Promise<void> {
  await api.post('/api/dispositivos/tokens', payload);
}
