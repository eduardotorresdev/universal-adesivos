import { useCallback, useMemo } from 'react';

import {
  TIPO_PRODUTO,
  useTiposProduto,
  type TipoProduto,
} from '@/modules/catalog/logic/useTiposProduto';
import type { FiltrosDraft } from '@/modules/catalog/logic/filtros';
import { semMarcaEModelo } from '@/modules/catalog/logic/arvore';

/**
 * Logic da CategoryBar: ponte entre a barra (label-driven) e o filtro de mais
 * alto nível do catálogo, "Tipo de produto" — a mesma abstração do FilterDrawer,
 * não as categorias granulares. Um chip = `filtros.tipo_produto` com um só tipo;
 * "Todos tipos" é o reset (remove só esse filtro, preserva os demais).
 */
const RESET_LABEL = 'Todos tipos';

export type CatalogCategorias = {
  items: string[];
  activeLabel: string;
  selectByLabel: (label: string) => void;
};

/** Chip ativo dada a seleção: nenhum tipo → reset; vários (via drawer) → nenhum chip. */
export function activeTipoLabel(tipos: TipoProduto[], filtros: FiltrosDraft): string {
  const selecionados = filtros[TIPO_PRODUTO] ?? [];
  if (selecionados.length === 0) return RESET_LABEL;
  if (selecionados.length > 1) return '';
  return tipos.find((t) => t.slug === selecionados[0])?.label ?? '';
}

/** Próxima seleção ao tocar num chip. */
export function selectTipo(tipos: TipoProduto[], filtros: FiltrosDraft, label: string): FiltrosDraft {
  const { [TIPO_PRODUTO]: _atual, ...resto } = filtros;
  const slug = tipos.find((t) => t.label === label)?.slug;
  // Marca/modelo pertencem ao tipo: trocar de tipo zera os dois.
  return label === RESET_LABEL || !slug ? semMarcaEModelo(resto) : semMarcaEModelo({ ...resto, [TIPO_PRODUTO]: [slug] });
}

export function useCatalogCategorias(
  filtros: FiltrosDraft,
  applyFiltros: (next: FiltrosDraft) => void,
): CatalogCategorias {
  const { tipos } = useTiposProduto();

  const items = useMemo(() => [RESET_LABEL, ...tipos.map((t) => t.label)], [tipos]);
  const activeLabel = useMemo(() => activeTipoLabel(tipos, filtros), [tipos, filtros]);

  const selectByLabel = useCallback(
    (label: string) => applyFiltros(selectTipo(tipos, filtros, label)),
    [tipos, filtros, applyFiltros],
  );

  return { items, activeLabel, selectByLabel };
}
