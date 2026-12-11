import { paraPayload } from '@/lib/variacoes';
import type { CartLineView } from '@/modules/cart';
import type { PedidoPayload } from '../services/pedidos';

export type CustomerData = {
  nome?: string;
  telefone?: string;
  /** Opt-in de WhatsApp do convidado (ADR 0016) — só entra no payload de guest. */
  optinWhatsapp?: boolean;
};

export function buildPedidoPayload(
  lines: CartLineView[],
  customer: CustomerData,
  isAuthenticated: boolean,
  /** Cupom do store do convidado — logado usa o cupom do carrinho no servidor. */
  cupomCodigo?: string | null,
): PedidoPayload {
  const produtos = lines.map((line) => ({
    id: line.produto_id,
    quantidade: line.qty,
    quantidade_produto: { id: line.quantidade_produto_id },
    // Variações (#180): o servidor recalcula a quantidade pela soma do detalhamento.
    ...(line.variacoes?.length ? { variacoes: paraPayload(line.variacoes) } : {}),
  }));

  if (isAuthenticated) {
    return { produtos };
  }

  return {
    nome: customer.nome,
    telefone: customer.telefone,
    produtos,
    ...(cupomCodigo ? { cupom_codigo: cupomCodigo } : {}),
    ...(customer.optinWhatsapp ? { optin_whatsapp: true } : {}),
  };
}
