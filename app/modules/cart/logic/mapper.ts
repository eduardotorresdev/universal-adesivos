/**
 * Mapeamentos do carrinho: API → view, buffer-convidado → view e view → buffer.
 * Unifica as duas fontes (servidor e buffer) numa única forma `CartView` para a
 * tela renderizar igual nos dois modos. Reusa `mapProdutoToProduct` (o seam de
 * catálogo) para a forma do produto.
 */
import type { ImageSourcePropType } from 'react-native';

import type { GuestCartLine } from '@/lib/cartStorage';
import { paraPayload } from '@/lib/variacoes';
import { mapProdutoToProduct } from '@/lib/produtoMapper';
import type { Pkg, Product } from '@/mocks/products';
import type { ApiCartResponse, CartBrindeView, CartLineView, CartView, ValidacaoResponse } from '../types';

/** Brinde vazio — guest sem carrinho servidor e fixtures antigas. */
export const EMPTY_BRINDE: CartBrindeView = { ganho: null, progresso: null, jaGanhoNoMes: null };

export const EMPTY_CART: CartView = {
  id: null,
  status: null,
  itens: [],
  cupom: null,
  desconto: 0,
  brinde: EMPTY_BRINDE,
};

/** Limita a fração da barra a [0, 1] (subtotal ≥ meta não estoura). */
function clamp01(v: number): number {
  return Math.max(0, Math.min(1, v));
}

/**
 * Deriva o brinde da resposta do servidor (ADR 0011). `ganho`/`progresso` são
 * independentes; `meta`/`falta` vêm do servidor (nunca constante local); o `ratio`
 * usa o `subtotal` BRUTO dos totais. Guest/fixture sem os campos → `EMPTY_BRINDE`.
 */
export function mapBrinde(res: {
  brinde?: ApiCartResponse['brinde'];
  totais?: Partial<Pick<ApiCartResponse['totais'], 'proximo_brinde' | 'subtotal' | 'brinde_ja_ganho_no_mes'>>;
}): CartBrindeView {
  const ganhoApi = res.brinde;
  const proximoApi = res.totais?.proximo_brinde;
  const jaGanhoApi = res.totais?.brinde_ja_ganho_no_mes;
  const subtotal = res.totais?.subtotal ?? 0;

  return {
    ganho: ganhoApi
      ? {
          brindeId: ganhoApi.brinde_id,
          nome: ganhoApi.nome,
          product: mapProdutoToProduct(ganhoApi.produto),
          quantidade: ganhoApi.quantidade,
        }
      : null,
    progresso: proximoApi
      ? {
          brindeId: proximoApi.brinde_id,
          nome: proximoApi.nome,
          product: mapProdutoToProduct(proximoApi.produto),
          quantidade: proximoApi.quantidade,
          meta: proximoApi.meta,
          falta: proximoApi.falta,
          ratio: clamp01(proximoApi.meta > 0 ? subtotal / proximoApi.meta : 0),
        }
      : null,
    jaGanhoNoMes: jaGanhoApi ? { brindeId: jaGanhoApi.brinde_id, product: mapProdutoToProduct(jaGanhoApi.produto) } : null,
  };
}

/** Preview `validacoes` (forma achatada) → brinde da view, pelo mesmo `mapBrinde`. */
export function mapValidacaoBrinde(preview: ValidacaoResponse): CartBrindeView {
  return mapBrinde({
    brinde: preview.brinde,
    totais: {
      proximo_brinde: preview.proximo_brinde,
      subtotal: preview.subtotal,
      brinde_ja_ganho_no_mes: preview.brinde_ja_ganho_no_mes,
    },
  });
}

/** Extrai a `uri` de um `ImageSourcePropType` (forma `{ uri }` dos produtos da API). */
function uriOf(img?: ImageSourcePropType): string | undefined {
  if (img && typeof img === 'object' && 'uri' in img && typeof img.uri === 'string') {
    return img.uri;
  }
  return undefined;
}

function indexOfEmbalagem(pkgs: Pkg[], quantidadeProdutoId: number): number {
  const i = pkgs.findIndex((p) => p.id === quantidadeProdutoId);
  return i >= 0 ? i : 0;
}

/** Carrinho do servidor → view. Carrega `cupom` e o `desconto` autoritativo. */
export function mapApiCartToView(res: ApiCartResponse): CartView {
  return {
    id: res.id,
    status: res.status,
    cupom: res.cupom ?? null,
    desconto: res.totais?.desconto ?? 0,
    brinde: mapBrinde(res),
    itens: (res.itens ?? []).map((it) => {
      const product = mapProdutoToProduct(it.produto);
      const quantidadeProdutoId = it.embalagem?.id ?? product.pkgs[0]?.id ?? 0;
      return {
        produto_id: it.produto.id,
        quantidade_produto_id: quantidadeProdutoId,
        qty: it.quantidade,
        pkgIndex: indexOfEmbalagem(product.pkgs, quantidadeProdutoId),
        product,
        variacoes: it.variacoes ?? null,
      };
    }),
  };
}

/**
 * Buffer do convidado → view (render offline a partir do snapshot leve). O cupom
 * (código do store local) e o `desconto` (preview do `validacoes`) vêm de fora —
 * o buffer só guarda linhas.
 */
export function mapBufferToView(
  lines: GuestCartLine[],
  opts: { cupomCodigo?: string | null; desconto?: number } = {},
): CartView {
  return {
    id: null,
    status: null,
    cupom: opts.cupomCodigo ? { codigo: opts.cupomCodigo } : null,
    desconto: opts.desconto ?? 0,
    // Buffer não guarda brinde: `useCart` compõe o preview `validacoes` por cima.
    brinde: EMPTY_BRINDE,
    itens: lines.map((l) => {
      const source = l.embalagens?.length
        ? l.embalagens
        : [{ id: l.quantidade_produto_id, label: l.label, price: l.price, prev: l.prev }];
      const pkgs: Pkg[] = source.map((e) => ({
        id: e.id,
        label: e.label,
        price: e.price,
        prev: e.prev,
        ...('quantidade' in e && e.quantidade ? { quantidade: e.quantidade } : {}),
        ...('unidade' in e && e.unidade ? { unidade: e.unidade } : {}),
      }));
      const product: Product = {
        id: l.produto_id,
        title: l.title,
        tag: '',
        img: l.img ? { uri: l.img } : undefined,
        pkgs,
        variacoes: l.grupos ?? [],
        ...(l.variantes?.length ? { variantes: l.variantes } : {}),
      };
      return {
        produto_id: l.produto_id,
        quantidade_produto_id: l.quantidade_produto_id,
        qty: l.quantidade,
        pkgIndex: indexOfEmbalagem(pkgs, l.quantidade_produto_id),
        product,
        variacoes: l.variacoes ?? null,
      };
    }),
  };
}

/** Linhas da view → `produtos` de `POST /carrinhos/validacoes` (preview do guest). */
export function viewToValidacaoProdutos(itens: CartLineView[]) {
  return itens.map((l) => ({
    id: l.produto_id,
    quantidade: l.qty,
    quantidade_produto: { id: l.quantidade_produto_id },
    ...(l.variacoes?.length ? { variacoes: paraPayload(l.variacoes) } : {}),
  }));
}

/** Buffer do convidado → payload de `POST /carrinhos/sincronizacoes` (merge no login). */
export function bufferToSyncItens(lines: GuestCartLine[]) {
  return lines.map((l) => ({
    produto_id: l.produto_id,
    quantidade_produto_id: l.quantidade_produto_id,
    quantidade: l.quantidade,
    ...(l.variacoes?.length ? { variacoes: paraPayload(l.variacoes) } : {}),
  }));
}

/** View → buffer do convidado (persistência otimista do guest). */
export function viewToBuffer(view: CartView): GuestCartLine[] {
  return view.itens.map((l) => {
    const pk = l.product.pkgs[l.pkgIndex];
    return {
      produto_id: l.produto_id,
      quantidade_produto_id: l.quantidade_produto_id,
      quantidade: l.qty,
      title: l.product.title,
      img: uriOf(l.product.img),
      label: pk?.label ?? '',
      price: pk?.price ?? 0,
      prev: pk?.prev,
      ...(l.product.variacoes?.length ? { grupos: l.product.variacoes } : {}),
      ...(l.product.variantes?.length ? { variantes: l.product.variantes } : {}),
      ...(l.variacoes?.length ? { variacoes: l.variacoes } : {}),
      embalagens: l.product.pkgs
        .filter((p): p is Pkg & { id: number } => typeof p.id === 'number')
        .map((p) => ({ id: p.id, label: p.label, price: p.price, prev: p.prev, ...(p.quantidade ? { quantidade: p.quantidade } : {}), ...(p.unidade ? { unidade: p.unidade } : {}) })),
    };
  });
}
