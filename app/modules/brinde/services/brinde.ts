/**
 * Service do Brinde — telemetria de `vista` sob o carrinho (ADR 0011, funil #95).
 * Espelha o service de impressão da Recomendação; o derive de `disparo`/`servida`
 * é do servidor, o app só registra a impressão da barra/linha ao renderizar.
 */
import { api } from '@/services/api';

export async function postBrindeImpressao(body: {
  brinde_id: number;
  device_id?: string;
}): Promise<void> {
  await api.post('/api/carrinhos/brindes/impressoes', body);
}
