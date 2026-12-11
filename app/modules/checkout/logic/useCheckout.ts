import { useQueryClient } from '@tanstack/react-query';
import { AxiosError } from 'axios';

import { clearGuestCupom, readCartBuffer, readGuestCupom, writeCartBuffer } from '@/lib/cartStorage';
import { cartKeys } from '@/modules/cart';
import { ordersKeys } from '@/modules/orders';
import type { CartLineView } from '@/modules/cart';
import type { CartValidationIssue } from '@/types/order';
import { postPedido } from '../services/pedidos';
import { brindeEsgotado } from './brindeEsgotado';
import { buildPedidoPayload, type CustomerData } from './buildPedidoPayload';

type CheckoutOk = { ok: true; pedido: { id: number }; brindeEsgotado: boolean };
type CheckoutStale = { ok: false; staleItems: CartValidationIssue[] };
/** Cupom ficou inválido entre aplicar e submeter (422 `CUPOM_*`) — ver ADR 0010. */
type CheckoutCouponError = { ok: false; couponErrorCode: string };
type CheckoutResult = CheckoutOk | CheckoutStale | CheckoutCouponError;

type SubmitOptions = {
  isAuthenticated: boolean;
  onSuccessClearCart: () => void;
  /** Brinde que a revisão mostrou como ganho — p/ avisar se não foi concedido. */
  brindeExibido?: { brindeId: number } | null;
};

async function aplicarVariacoesCorrigidas(issues: CartValidationIssue[]) {
  const corrigidas = new Map(
    issues.filter((i) => i.variacoes_alteradas).map((i) => [i.produto_id, i.resolved_variacoes ?? null]),
  );
  if (corrigidas.size === 0) return;

  const buffer = await readCartBuffer();
  await writeCartBuffer(
    buffer.map((linha) => {
      if (!corrigidas.has(linha.produto_id)) return linha;
      const variacoes = corrigidas.get(linha.produto_id) ?? null;
      const total = (variacoes ?? []).reduce((soma, v) => soma + v.quantidade, 0);
      return { ...linha, variacoes, quantidade: total > 0 ? total : linha.quantidade };
    }),
  );
}

export function useCheckout() {
  const queryClient = useQueryClient();

  async function submit(
    lines: CartLineView[],
    customer: CustomerData,
    { isAuthenticated, onSuccessClearCart, brindeExibido }: SubmitOptions,
  ): Promise<CheckoutResult> {
    if (!isAuthenticated) {
      if (!customer.nome?.trim() || !customer.telefone?.trim()) {
        throw new Error('Nome e telefone são obrigatórios para convidados.');
      }
    }

    // Convidado congela o cupom do store local no pedido; logado usa o do carrinho.
    const cupomCodigo = isAuthenticated ? null : await readGuestCupom();
    const payload = buildPedidoPayload(lines, customer, isAuthenticated, cupomCodigo);

    try {
      const pedido = await postPedido(payload);
      onSuccessClearCart();
      queryClient.invalidateQueries({ queryKey: ordersKeys.all });
      return { ok: true, pedido, brindeEsgotado: brindeEsgotado(brindeExibido, pedido.brinde) };
    } catch (err) {
      if (err instanceof AxiosError && err.response?.status === 422) {
        const data = err.response.data;
        if (data?.code === 'CART_ITEM_STALE_QUANTIDADE') {
          // Convidado: o buffer local é a fonte, então o detalhamento corrigido pelo
          // servidor (#180) precisa ser gravado nele — senão o pedido nunca fecha.
          if (!isAuthenticated) await aplicarVariacoesCorrigidas(data.items ?? []);
          queryClient.invalidateQueries({ queryKey: cartKeys.all });
          return { ok: false, staleItems: data.items ?? [] };
        }
        if (typeof data?.code === 'string' && data.code.startsWith('CUPOM_')) {
          // Auto-heal: logado revalida no próximo GET; convidado limpa o store local
          // (o cupom inválido não pode reaparecer na próxima montagem).
          if (!isAuthenticated) await clearGuestCupom();
          queryClient.invalidateQueries({ queryKey: cartKeys.all });
          return { ok: false, couponErrorCode: data.code };
        }
      }
      throw err;
    }
  }

  return { submit };
}
