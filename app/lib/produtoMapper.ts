/**
 * Mapeamento forma-da-API → forma-da-view: `Produto` (payload de listagem) vira
 * `Product` (o que os cards/linhas renderizam). É o seam compartilhado entre os
 * módulos que consomem `/api/produtos` (catálogo e busca) — por isso vive em
 * `lib/` (regra promote-to-lib: subiu ao ser usado por >1 módulo).
 */
import type { Pkg, Product } from '@/mocks';
import type { Produto } from '@/types/catalog';
import { gruposDeVariantes, limparGrupos, limparVariantes } from './variacoes';

export function mapProdutoToProduct(produto: Produto): Product {
  const quantidades = produto.quantidades ?? [];

  const pkgs: Pkg[] = quantidades.map((q) => ({
    id: q.id,
    label: q.label,
    price: q.price,
    prev: q.prev_price ?? undefined,
    quantidade: q.quantidade,
    ...(q.unidade ? { unidade: q.unidade } : {}),
  }));

  const images = (produto.fotos ?? [])
    .map((foto) => foto.url)
    .filter((u): u is string => !!u)
    .map((uri) => ({ uri }));
  const url = produto.fotos?.[0]?.url ?? undefined;
  const thumbUrl = produto.fotos?.[0]?.thumb_url ?? url;

  const variantes = limparVariantes(produto.variantes);
  const grupos = limparGrupos(produto.variacoes);

  return {
    id: produto.id,
    title: produto.title,
    tag: produto.categoria?.title ?? '',
    pkgs,
    img: url ? { uri: url } : undefined,
    images,
    thumb: thumbUrl ? { uri: thumbUrl } : undefined,
    promo: quantidades.some((q) => q.prev_price != null),
    single: quantidades.length === 1,
    // `lanc` omitido: não há flag de lançamento por-produto no payload de listagem.
    // `exclusivo` (ADR 0015/#121): ausente/false = produto aberto (comportamento atual).
    exclusivo: produto.exclusivo === true,
    variacoes: grupos.length ? grupos : gruposDeVariantes(variantes),
    ...(variantes.length ? { variantes } : {}),
  };
}
