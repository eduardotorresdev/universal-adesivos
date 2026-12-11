/**
 * Query do carrinho (React Query) com **revalidação SWR** a todo render: o
 * `queryFn` escolhe a fonte pelo login — servidor (`GET /api/carrinhos`) quando
 * Cliente, buffer local quando convidado — e devolve a `CartView` já mapeada.
 */
import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { readCartBuffer, readGuestCupom } from '@/lib/cartStorage';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { getDeviceId } from '@/lib/deviceId';
import { mapApiCartToView, mapBufferToView, viewToValidacaoProdutos } from '../logic/mapper';
import { getCart, validateCart } from '../services/cart';
import type { CartLineView, CartView, ValidacaoResponse } from '../types';
import { cartKeys } from './cartKeys';

export function useCartQuery(authed: boolean) {
  return useQuery<CartView>({
    queryKey: cartKeys.scope(authed),
    queryFn: async () => {
      if (authed) return mapApiCartToView(await getCart());
      // Convidado: buffer + código do cupom persistido. O `desconto` não é
      // persistido (re-previsto via `validacoes` ao aplicar); no cold-start fica
      // 0 até o próximo preview — o código sobrevive para o checkout/login.
      const [lines, cupomCodigo] = await Promise.all([readCartBuffer(), readGuestCupom()]);
      return mapBufferToView(lines, { cupomCodigo });
    },
    // Cliente: revalida ao abrir o carrinho (SWR — sobrevive entre aparelhos).
    // Convidado: o buffer local é a fonte; lê uma vez e segue por update otimista
    // (`setQueryData` + escrita no buffer) — sem refetch que atropele o otimista.
    staleTime: authed ? 0 : Infinity,
    refetchOnMount: authed ? 'always' : false,
    refetchOnWindowFocus: authed,
    refetchOnReconnect: authed,
  });
}

export const GUEST_PREVIEW_DEBOUNCE_MS = 400;

/** Assinatura da cesta p/ a chave do preview (ordem e embalagem contam). */
export function fingerprint(itens: CartLineView[]): string {
  return itens.map((l) => `${l.produto_id}:${l.quantidade_produto_id}:${l.qty}${l.variacoes?.length ? `:${JSON.stringify(l.variacoes)}` : ''}`).join('|');
}

/**
 * Preview do convidado (`POST /carrinhos/validacoes`) **fora** da fonte do
 * carrinho: o buffer renderiza na hora e o brinde/desconto chegam por cima.
 * Chave debounced (N toques no stepper = 1 POST — cada POST grava evento de
 * brinde). `data` pode ser o preview anterior (placeholder); `fresh` diz se é o atual.
 */
export const guestPreviewKey = (sig: string, cupom: string | null) =>
  [...cartKeys.scope(false), 'preview', sig, cupom] as const;

export function useGuestPreviewQuery(itens: CartLineView[], cupomCodigo: string | null, enabled: boolean) {
  const sig = fingerprint(itens);
  const debouncedSig = useDebouncedValue(sig, GUEST_PREVIEW_DEBOUNCE_MS);
  const debouncedCupom = useDebouncedValue(cupomCodigo, GUEST_PREVIEW_DEBOUNCE_MS);

  const query = useQuery<ValidacaoResponse>({
    queryKey: guestPreviewKey(debouncedSig, debouncedCupom),
    queryFn: async () =>
      validateCart({
        produtos: viewToValidacaoProdutos(itens),
        cupom_codigo: debouncedCupom ?? undefined,
        device_id: await getDeviceId(),
      }),
    // Só busca com a chave assentada: aí `itens` correspondem a `debouncedSig`.
    enabled: enabled && itens.length > 0 && debouncedSig === sig,
    staleTime: Infinity,
    retry: false,
    // Mantém o brinde anterior enquanto o novo chega (sem layout pulando sob o dedo).
    placeholderData: keepPreviousData,
  });

  const isCurrent = debouncedSig === sig && debouncedCupom === cupomCodigo;
  const data = itens.length > 0 && !query.isError ? query.data : undefined;
  // `fresh` = resposta da cesta/cupom atuais (não placeholder): só aí o desconto vale.
  return { data, fresh: !!data && isCurrent && !query.isPlaceholderData };
}
