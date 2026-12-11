import { api } from '@/services/api';
import type { PedidoResumo } from '@/types/order';

export type PedidoPayload = {
  nome?: string;
  telefone?: string;
  observacoes?: string;
  /** Cupom do convidado (logado usa o cupom persistido no carrinho). */
  cupom_codigo?: string;
  /** Opt-in de WhatsApp do convidado (ADR 0016) — vira consentimento no backend. */
  optin_whatsapp?: boolean;
  produtos: Array<{
    id: number;
    quantidade: number;
    quantidade_produto: { id: number };
    /** Detalhamento por combinação/variante (contrato legado: opcoes + quantidade). */
    variacoes?: { opcoes: string[]; quantidade: number }[];
  }>;
};

export async function postPedido(payload: PedidoPayload): Promise<PedidoResumo> {
  const response = await api.post<PedidoResumo>('/api/pedidos', payload);
  return response.data;
}
