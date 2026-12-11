/**
 * Service das preferências do onboarding. Auth opcional (o client `api` injeta o
 * Bearer quando há sessão): o convidado é identificado pelo `dispositivo_id`; o
 * Cliente logado também ganha o Consentimento de WhatsApp no servidor.
 *
 *   POST /api/preferencias {dispositivo_id, interesses, optin_whatsapp, origem}
 *
 * `interesses` são slugs do filtro "Tipo de produto" do catálogo.
 */
import { api } from '@/services/api';

export type PreferenciasPayload = {
  dispositivo_id: string;
  interesses: string[];
  optin_whatsapp: boolean;
  origem: string;
};

export async function enviarPreferencias(payload: PreferenciasPayload): Promise<void> {
  await api.post('/api/preferencias', payload);
}
