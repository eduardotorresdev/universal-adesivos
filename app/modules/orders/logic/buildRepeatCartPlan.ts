/**
 * Regra pura de "repetir pedido" (#77): itens do pedido → plano de carrinho com
 * refs atuais. Sem I/O — quem busca os produtos atuais é `useRepeatOrder`.
 */
import type { Product } from '@/mocks/products';
import { mapProdutoToProduct } from '@/lib/produtoMapper';
import type { Produto, ProdutoQuantidade } from '@/types/catalog';
import type { VariacaoLinha } from '@/lib/variacoes';
import type { ApiPedidoItem } from '../types';

export type RepeatFetchTarget = { produtoId: number; item: ApiPedidoItem };

/** Separa itens buscáveis (produto ainda existe) dos já sabidamente sumidos. */
export function planRepeatFetches(itens: ApiPedidoItem[]): {
  targets: RepeatFetchTarget[];
  skippedNoProduct: ApiPedidoItem[];
} {
  const targets: RepeatFetchTarget[] = [];
  const skippedNoProduct: ApiPedidoItem[] = [];

  for (const item of itens) {
    // Brinde não se repete: é concedido pelo motor no checkout, nunca item pago.
    if (item.brinde) continue;
    if (item.original_id != null) {
      targets.push({ produtoId: item.original_id, item });
    } else {
      skippedNoProduct.push(item);
    }
  }

  return { targets, skippedNoProduct };
}

export type RepeatLine = {
  product: Product;
  quantidade_produto_id: number;
  quantidade: number;
  /** Embalagem congelada do pedido não existe mais no produto vivo — substituída. */
  changedPkg: boolean;
  /** Variações do pedido (#180) — o servidor descarta as que saíram do produto. */
  variacoes?: VariacaoLinha[] | null;
};

/** Embalagem de `quantidade` mais próxima da congelada; empate/sem info → a primeira. */
function closestQuantidade(qs: ProdutoQuantidade[], target?: number): ProdutoQuantidade {
  if (target == null) return qs[0];
  return qs.reduce((best, q) => (Math.abs(q.quantidade - target) < Math.abs(best.quantidade - target) ? q : best), qs[0]);
}

/** Monta o plano final a partir dos produtos já buscados (ou `null` se sumiram/404). */
export function buildRepeatCartPlan(
  resolved: Array<{ item: ApiPedidoItem; produto: Produto | null }>,
): { lines: RepeatLine[]; skipped: ApiPedidoItem[] } {
  const lines: RepeatLine[] = [];
  const skipped: ApiPedidoItem[] = [];

  for (const { item, produto } of resolved) {
    if (item.brinde) continue;
    if (!produto || produto.quantidades.length === 0) {
      skipped.push(item);
      continue;
    }

    // `quantidades.id` do item é uma linha-snapshot própria do pedido (mesma tabela
    // polimórfica, produto_type=PedidoProduto) — nunca é o mesmo id da linha viva do
    // produto. A identidade estável do "tipo de embalagem" é `quantidade_tipo_id`.
    const frozenTipoId = item.quantidades?.quantidade_tipo_id;
    const exact = frozenTipoId != null ? produto.quantidades.find((q) => q.quantidade_tipo_id === frozenTipoId) : undefined;
    const chosen = exact ?? closestQuantidade(produto.quantidades, item.quantidades?.quantidade);

    lines.push({
      product: mapProdutoToProduct(produto),
      quantidade_produto_id: chosen.id,
      quantidade: item.quantidade,
      changedPkg: !exact,
      ...(item.variacoes?.length ? { variacoes: item.variacoes } : {}),
    });
  }

  return { lines, skipped };
}
