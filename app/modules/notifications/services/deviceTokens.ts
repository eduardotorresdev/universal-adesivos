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
import { writeOfertas } from '@/modules/notifications/services/ofertasStorage';
import type { DeviceTokenPayload } from '@/modules/notifications/types';
import { api } from '@/services/api';

export async function registerDeviceToken(payload: DeviceTokenPayload): Promise<void> {
  const response = await api.post<{ data: { ofertas?: boolean } }>('/api/dispositivos/tokens', payload);
  // O estado vem do backend: cobre conta excluída e opt-out feito em outro aparelho.
  await writeOfertas(response.data.data.ofertas === true);
}
