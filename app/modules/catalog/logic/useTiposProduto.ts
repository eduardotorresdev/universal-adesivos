import { useMemo } from 'react';

import { useFiltrosQuery } from '@/modules/catalog/queries/filtros';
import type { FiltroCatalogo } from '@/types/catalog';

/** Filtro de mais alto nível do catálogo (Adesivos, Capas, Kit tank…). */
export const TIPO_PRODUTO = 'tipo_produto';

export type TipoProduto = { slug: string; label: string };

/** Opções do filtro "Tipo de produto" — a mesma abstração do FilterDrawer. */
export function tiposProduto(defs: FiltroCatalogo[]): TipoProduto[] {
  const filtro = defs.find((f) => f.slug === TIPO_PRODUTO);
  return (filtro?.options ?? []).map((o) => ({ slug: o.slug, label: o.label }));
}

/**
 * Tipos de produto para quem não quer lidar com a taxonomia granular de
 * categorias (ex.: interesses do onboarding). Reaproveita o cache das
 * definições de filtro do catálogo.
 */
export function useTiposProduto() {
  const { data, isLoading } = useFiltrosQuery();
  const tipos = useMemo(() => tiposProduto(data ?? []), [data]);
  return { tipos, isLoading };
}
