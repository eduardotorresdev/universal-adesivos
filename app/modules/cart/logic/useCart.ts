/**
 * `useCart` — a regra de negócio do carrinho, abstraindo **buffer-convidado ↔
 * carrinho-servidor** atrás de uma única API para os presenters.
 *
 * Fonte: `useCartQuery` (servidor quando logado, buffer quando convidado), com
 * **revalidação SWR**. Escritas são **otimistas**: aplicam um reducer puro
 * (`applyCartOp`) ao cache na hora; logado confirma no servidor (e reconcilia com
 * a resposta, rollback em erro), convidado persiste no buffer. Servidor é a fonte
 * da verdade — ver `docs/adr/0007`.
 */
import { useCallback, useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { AxiosError } from 'axios';
import { router } from 'expo-router';

import { clearGuestCupom, writeCartBuffer, writeGuestCupom } from '@/lib/cartStorage';
import { getDeviceId } from '@/lib/deviceId';
import type { Product } from '@/mocks/products';
import { temVariacoes, totalDe, type VariacaoLinha } from '@/lib/variacoes';
import { useAuth } from '@/providers/AuthProvider';
import { fingerprint, guestPreviewKey, useCartQuery, useGuestPreviewQuery } from '../queries/cart';
import { cartKeys } from '../queries/cartKeys';
import {
  addItem,
  applyCoupon as applyCouponService,
  clearItems,
  patchItem,
  removeCoupon as removeCouponService,
  removeItem,
  syncCart,
  validateCart,
} from '../services/cart';
import type { AddToCartInput, CartLineView, CartView } from '../types';
import { couponMessage } from './couponMessages';
import { EMPTY_BRINDE, EMPTY_CART, mapApiCartToView, mapValidacaoBrinde, viewToValidacaoProdutos, viewToBuffer } from './mapper';
import { computeCartTotals } from './totals';

/** Linha para `replaceAll` — `quantidade` é o valor final, não um incremento. */
export type ReplaceCartLine = {
  product: Product;
  quantidade_produto_id: number;
  quantidade: number;
  variacoes?: VariacaoLinha[] | null;
};

type CartOp =
  | { type: 'upsert'; input: AddToCartInput }
  | { type: 'setQty'; produtoId: number; qty: number }
  | { type: 'setEmbalagem'; produtoId: number; quantidadeProdutoId: number }
  | { type: 'remove'; produtoId: number }
  | { type: 'clear' }
  | { type: 'replaceAll'; lines: ReplaceCartLine[] };

function buildLine(input: AddToCartInput, qty: number, variacoes: VariacaoLinha[] | null = null): CartLineView {
  const pkgs = input.product.pkgs;
  const i = pkgs.findIndex((p) => p.id === input.quantidade_produto_id);
  return {
    produto_id: input.product.id,
    quantidade_produto_id: input.quantidade_produto_id,
    qty,
    pkgIndex: i >= 0 ? i : 0,
    product: input.product,
    variacoes,
  };
}

/** Reducer puro do carrinho — base do update otimista (guest e server). */
export function applyCartOp(view: CartView, op: CartOp): CartView {
  switch (op.type) {
    case 'upsert': {
      const existing = view.itens.find((l) => l.produto_id === op.input.product.id);
      // Com detalhamento (#180) a linha recebe o valor final: qty = soma das combinações.
      const variacoes = op.input.variacoes?.length ? op.input.variacoes : null;
      const qty = variacoes ? totalDe(variacoes) : (existing?.qty ?? 0) + (op.input.quantidade ?? 1);
      const line = buildLine(op.input, qty, variacoes);
      return {
        ...view,
        itens: existing
          ? view.itens.map((l) => (l.produto_id === line.produto_id ? line : l))
          : [...view.itens, line],
      };
    }
    case 'setQty': {
      if (op.qty <= 0) {
        return { ...view, itens: view.itens.filter((l) => l.produto_id !== op.produtoId) };
      }
      return {
        ...view,
        itens: view.itens.map((l) => (l.produto_id === op.produtoId ? { ...l, qty: op.qty } : l)),
      };
    }
    case 'setEmbalagem': {
      return {
        ...view,
        itens: view.itens.map((l) => {
          if (l.produto_id !== op.produtoId) return l;
          const i = l.product.pkgs.findIndex((p) => p.id === op.quantidadeProdutoId);
          return { ...l, quantidade_produto_id: op.quantidadeProdutoId, pkgIndex: i >= 0 ? i : l.pkgIndex };
        }),
      };
    }
    case 'remove':
      return { ...view, itens: view.itens.filter((l) => l.produto_id !== op.produtoId) };
    case 'clear':
      return { ...view, itens: [] };
    case 'replaceAll':
      return {
        ...view,
        itens: op.lines.map((l) =>
          buildLine(
            { product: l.product, quantidade_produto_id: l.quantidade_produto_id, quantidade: l.quantidade },
            l.quantidade,
            l.variacoes?.length ? l.variacoes : null,
          ),
        ),
      };
  }
}

export function useCart() {
  const { isAuthenticated } = useAuth();
  const qc = useQueryClient();
  const key = cartKeys.scope(isAuthenticated);

  const query = useCartQuery(isAuthenticated);
  const base = query.data ?? EMPTY_CART;
  // Convidado: brinde/desconto do preview por cima do buffer (sem bloquear o
  // render). Brinde segue o último preview (placeholder) até o novo chegar; o
  // desconto só muda com preview `fresh` — senão fica o que já está na tela.
  const preview = useGuestPreviewQuery(base.itens, base.cupom?.codigo ?? null, !isAuthenticated);
  const shownDesconto = useRef(base.desconto);
  const lastBaseDesconto = useRef(base.desconto);
  let view = base;
  if (!isAuthenticated) {
    const p = preview.data;
    if (base.desconto !== lastBaseDesconto.current) {
      // applyCoupon/removeCoupon gravaram um desconto autoritativo no cache.
      lastBaseDesconto.current = base.desconto;
      shownDesconto.current = base.desconto;
    } else if (preview.fresh && p) {
      shownDesconto.current = base.cupom ? (p.cupom_erro ? 0 : p.desconto) : base.desconto;
    } else if (!base.cupom) {
      shownDesconto.current = 0;
    }
    view = {
      ...base,
      brinde: p ? mapValidacaoBrinde(p) : EMPTY_BRINDE,
      desconto: shownDesconto.current,
    };
  }

  // `cupom`/`desconto` moram no cache do React Query (compartilhados entre telas);
  // `couponPending`/`couponError` são estado local **por instância** do hook — o
  // erro é transitório da interação e some ao trocar de tela (cada tela chama
  // `useCart()`), diferente do cupom aplicado, que persiste.
  const [couponPending, setCouponPending] = useState(false);
  const [couponError, setCouponError] = useState<string | null>(null);

  const run = useCallback(
    async (op: CartOp, server: (next: CartView) => Promise<import('../types').ApiCartResponse>) => {
      if (isAuthenticated) {
        // Cancela a revalidação SWR em voo: sem isso, um refetch do servidor pode
        // resolver depois e sobrescrever o update otimista (padrão React Query).
        await qc.cancelQueries({ queryKey: key });
        const prev = qc.getQueryData<CartView>(key) ?? EMPTY_CART;
        qc.setQueryData<CartView>(key, applyCartOp(prev, op)); // otimista
        try {
          const res = await server(applyCartOp(prev, op));
          qc.setQueryData<CartView>(key, mapApiCartToView(res)); // verdade do servidor
        } catch (e) {
          qc.setQueryData<CartView>(key, prev); // rollback
          throw e;
        }
      } else {
        // Convidado: o buffer é a fonte (não há refetch que atropele) — basta o
        // setQueryData + persistir no buffer.
        const prev = qc.getQueryData<CartView>(key) ?? EMPTY_CART;
        const next = applyCartOp(prev, op);
        qc.setQueryData<CartView>(key, next);
        await writeCartBuffer(viewToBuffer(next));
      }
    },
    [qc, key, isAuthenticated],
  );

  const add = useCallback(
    async (input: AddToCartInput) => {
      // Produto com variações (#180) só entra no carrinho pela grade da tela do
      // produto: "Adicionar" de card/lightbox/favoritos/recomendação leva até lá.
      if (temVariacoes(input.product) && !input.variacoes?.length) {
        router.push(`/produto/${input.product.id}`);
        return;
      }
      return run({ type: 'upsert', input }, (next) => {
        const line = next.itens.find((l) => l.produto_id === input.product.id);
        return addItem({
          produto_id: input.product.id,
          quantidade_produto_id: input.quantidade_produto_id,
          quantidade: line?.qty ?? input.quantidade ?? 1,
          ...(input.variacoes?.length ? { variacoes: input.variacoes } : {}),
        });
      });
    },
    [run],
  );

  const setQty = useCallback(
    async (produtoId: number, qty: number) => {
      // Linha detalhada por combinação: o total não se edita solto (qual cor mudou?).
      const atual = (qc.getQueryData<CartView>(key) ?? EMPTY_CART).itens.find((l) => l.produto_id === produtoId);
      if (qty > 0 && atual?.variacoes?.length) {
        router.push(`/produto/${produtoId}`);
        return;
      }
      return run({ type: 'setQty', produtoId, qty }, () =>
        qty <= 0 ? removeItem(produtoId) : patchItem(produtoId, { quantidade: qty }),
      );
    },
    [run, qc, key],
  );

  const setEmbalagem = useCallback(
    (produtoId: number, quantidadeProdutoId: number) =>
      run({ type: 'setEmbalagem', produtoId, quantidadeProdutoId }, () =>
        patchItem(produtoId, { quantidade_produto_id: quantidadeProdutoId }),
      ),
    [run],
  );

  const remove = useCallback(
    (produtoId: number) => run({ type: 'remove', produtoId }, () => removeItem(produtoId)),
    [run],
  );

  // Convidado: o buffer local guarda cópia do produto; linha que o servidor
  // devolve morta (apagada/inativa no CMS) sai do carrinho e do buffer.
  const preview_items = preview.fresh ? preview.data?.items : undefined;
  useEffect(() => {
    if (isAuthenticated || !preview_items) return;
    for (const it of preview_items) {
      if (it.resolved_quantidade == null && it.produto_id != null) void remove(it.produto_id);
    }
  }, [isAuthenticated, preview_items, remove]);

  const clear = useCallback(() => run({ type: 'clear' }, () => clearItems()), [run]);

  /**
   * Escreve N linhas de uma vez (ex.: repetir pedido) — 1 request em lote via
   * `syncCart` em vez de N `add()` sequenciais. Não faz merge: chame depois de
   * `clear()` para semântica de replace (o próprio `sync` só une com o que já
   * está no servidor).
   */
  const replaceAll = useCallback(
    (lines: ReplaceCartLine[]) =>
      run({ type: 'replaceAll', lines }, () =>
        syncCart({
          itens: lines.map((l) => ({
            produto_id: l.product.id,
            quantidade_produto_id: l.quantidade_produto_id,
            quantidade: l.quantidade,
            ...(l.variacoes?.length ? { variacoes: l.variacoes } : {}),
          })),
        }),
      ),
    [run],
  );

  /**
   * Aplica um cupom — **autoritativo** (sem otimismo: `fixed` é capado ao subtotal,
   * um palpite mentiria). Logado: `POST /cupons`, a resposta do servidor substitui
   * o cache. Convidado: `POST /validacoes` faz o preview ao vivo (traz `desconto`)
   * e guarda o código no store local. `couponError` recebe a mensagem PT-BR do
   * caso (422 `code` logado, `cupom_erro` guest).
   */
  const applyCoupon = useCallback(
    async (codigo: string) => {
      const trimmed = codigo.trim();
      if (!trimmed || couponPending) return;
      setCouponPending(true);
      setCouponError(null);
      try {
        if (isAuthenticated) {
          await qc.cancelQueries({ queryKey: key });
          const res = await applyCouponService(trimmed);
          qc.setQueryData<CartView>(key, mapApiCartToView(res));
        } else {
          const prev = qc.getQueryData<CartView>(key) ?? EMPTY_CART;
          // `validacoes` exige `produtos` não-vazio (min:1) — carrinho vazio viraria
          // 422 sem `code`, caindo no fallback genérico. Barra antes com msg clara.
          if (prev.itens.length === 0) {
            setCouponError('Adicione itens ao carrinho antes de aplicar um cupom.');
            return;
          }
          const preview = await validateCart({
            produtos: viewToValidacaoProdutos(prev.itens),
            cupom_codigo: trimmed,
            device_id: await getDeviceId(),
          });
          if (preview.cupom_erro) {
            setCouponError(couponMessage(preview.cupom_erro));
            return;
          }
          await writeGuestCupom(trimmed);
          qc.setQueryData<CartView>(key, {
            ...prev,
            cupom: { codigo: trimmed },
            desconto: preview.desconto,
          });
          // Semeia o preview com esta resposta: evita um 2º POST quando a chave assentar.
          qc.setQueryData(guestPreviewKey(fingerprint(prev.itens), trimmed), preview);
        }
      } catch (e) {
        if (e instanceof AxiosError && e.response?.status === 422) {
          setCouponError(couponMessage(e.response.data?.code));
        } else {
          setCouponError(couponMessage(null));
        }
      } finally {
        setCouponPending(false);
      }
    },
    [qc, key, isAuthenticated, couponPending],
  );

  /** Remove o cupom — autoritativo (logado: DELETE; guest: limpa store + desconto 0). */
  const removeCoupon = useCallback(async () => {
    if (couponPending) return;
    setCouponPending(true);
    setCouponError(null);
    try {
      if (isAuthenticated) {
        await qc.cancelQueries({ queryKey: key });
        const res = await removeCouponService();
        qc.setQueryData<CartView>(key, mapApiCartToView(res));
      } else {
        await clearGuestCupom();
        const prev = qc.getQueryData<CartView>(key) ?? EMPTY_CART;
        qc.setQueryData<CartView>(key, { ...prev, cupom: null, desconto: 0 });
      }
    } catch {
      setCouponError(couponMessage(null));
    } finally {
      setCouponPending(false);
    }
  }, [qc, key, isAuthenticated, couponPending]);

  const totais = computeCartTotals(view.itens, { desconto: view.desconto });
  // Badge e "Subtotal · N itens" contam **linhas distintas**, não a soma das
  // quantidades: 3 unidades do mesmo produto são 1 item na leitura do usuário.
  const count = totais.itens_count;

  return {
    itens: view.itens,
    count,
    subtotal: totais.subtotal,
    totais,
    cupom: view.cupom,
    brinde: view.brinde,
    isLoading: query.isPending,
    lineFor: (produtoId: number) => view.itens.find((l) => l.produto_id === produtoId),
    add,
    setQty,
    setEmbalagem,
    remove,
    clear,
    replaceAll,
    applyCoupon,
    removeCoupon,
    couponPending,
    couponError,
  };
}
