/**
 * Helper cross-módulo: varre os caches React Query das listagens (catálogo/busca)
 * pelo `Produto` cru de um `id`. Único ponto de acoplamento entre `modules/product`
 * e os caches de catálogo/busca — registrado no ADR `docs/adr/0003`.
 *
 * Listagem e detalhe consomem `GET /api/produtos` com as mesmas relações
 * (`Categoria`, `Fotos[]`, `Quantidades[]`, `description`), então o produto já
 * carregado na grade serve de `initialData` do detalhe — abrir a interna não
 * precisa de skeleton quando o cache está quente.
 */
import type { InfiniteData, QueryClient } from '@tanstack/react-query';
import type { Produto, ProdutosPage } from '@/types/catalog';

// Prefixos das listagens paginadas que carregam o mesmo Produto cru do detalhe.
const LIST_PREFIXES = [
  ['catalog', 'produtos'],
  ['search', 'produtos'],
] as const;

/** Devolve o Produto cru por `id`, se já carregado em catálogo/busca; senão `undefined`. */
export function findProdutoInCache(client: QueryClient, id: number): Produto | undefined {
  if (!Number.isInteger(id) || id <= 0) return undefined;
  for (const prefix of LIST_PREFIXES) {
    // Match por prefixo → todas as páginas de todas as variações de `params`.
    const entries = client.getQueriesData<InfiniteData<ProdutosPage>>({ queryKey: prefix });
    for (const [, data] of entries) {
      const hit = data?.pages.flatMap((p) => p.data).find((prod) => prod.id === id);
      if (hit) return hit;
    }
  }
  return undefined;
}
