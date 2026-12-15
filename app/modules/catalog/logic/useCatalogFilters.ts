import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import {
  dependsOnMap,
  pruneCascade,
  toggleOpcao,
  visibleSections,
  type FiltrosDraft,
} from '@/modules/catalog/logic/filtros';
import { contarFiltrosDoDrawer, daBarra } from '@/modules/catalog/logic/barra';
import {
  useFiltrosPreviewQuery,
  useFiltrosQuery,
} from '@/modules/catalog/queries/filtros';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import type {
  FiltroCatalogo,
  FiltroPreviewOption,
  FiltrosPreviewParams,
} from '@/types/catalog';

const PREVIEW_LIMIT = 8;
const PREVIEW_DEBOUNCE_MS = 300;

/**
 * Logic do FilterDrawer: dona das definições (taxonomia), do draft em edição, do
 * preview ao vivo (debounced) e da cascata `depends_on`. Devolve seções prontas
 * (gated/ordenadas) + helpers de seleção/contagem para o drawer só renderizar.
 */
export type CatalogFilters = {
  sections: FiltroCatalogo[];
  draft: FiltrosDraft;
  isLoadingDefs: boolean;
  /** Total ao vivo do preview (rodapé "Ver N produtos"). */
  total?: number;
  filterCount: number;
  isSelected: (filtroSlug: string, opcaoSlug: string) => boolean;
  toggle: (filtroSlug: string, opcaoSlug: string) => void;
  preview: (filtroSlug: string, opcaoSlug: string) => FiltroPreviewOption | undefined;
  clearAll: () => void;
};

export function useCatalogFilters(opts: {
  committed: FiltrosDraft;
  previewParams: FiltrosPreviewParams;
  enabled: boolean;
}): CatalogFilters {
  const { committed, previewParams, enabled } = opts;

  const defsQuery = useFiltrosQuery();
  const defs = useMemo(() => defsQuery.data ?? [], [defsQuery.data]);
  const depMap = useMemo(() => dependsOnMap(defs), [defs]);

  const [draft, setDraft] = useState<FiltrosDraft>(committed);

  // Semeia o draft do committed quando o drawer ABRE (transição false→true).
  const wasEnabled = useRef(false);
  useEffect(() => {
    if (enabled && !wasEnabled.current) setDraft(committed);
    wasEnabled.current = enabled;
  }, [enabled, committed]);

  const debouncedDraft = useDebouncedValue(draft, PREVIEW_DEBOUNCE_MS);

  const previewQueryParams = useMemo<FiltrosPreviewParams>(
    () => ({ ...previewParams, filtros: debouncedDraft, previewLimit: PREVIEW_LIMIT }),
    [previewParams, debouncedDraft],
  );
  const previewQuery = useFiltrosPreviewQuery(previewQueryParams, enabled);

  const previewIndex = useMemo(() => {
    const map = new Map<string, Map<string, FiltroPreviewOption>>();
    previewQuery.data?.filtros.forEach((filtro) => {
      const inner = new Map<string, FiltroPreviewOption>();
      filtro.options.forEach((option) => inner.set(option.slug, option));
      map.set(filtro.slug, inner);
    });
    return map;
  }, [previewQuery.data]);

  // Marca, modelo e ano ficam na barra (categorização v2): fora do drawer, mas seguem no draft (contexto da contagem).
  const sections = useMemo(() => visibleSections(defs, draft).filter((f) => !daBarra(f.slug)), [defs, draft]);
  const filterCount = useMemo(() => contarFiltrosDoDrawer(draft), [draft]);

  const toggle = useCallback(
    (filtroSlug: string, opcaoSlug: string) => {
      setDraft((prev) => pruneCascade(toggleOpcao(prev, filtroSlug, opcaoSlug), depMap));
    },
    [depMap],
  );

  const isSelected = useCallback(
    (filtroSlug: string, opcaoSlug: string) =>
      (draft[filtroSlug] ?? []).includes(opcaoSlug),
    [draft],
  );

  const preview = useCallback(
    (filtroSlug: string, opcaoSlug: string) =>
      previewIndex.get(filtroSlug)?.get(opcaoSlug),
    [previewIndex],
  );

  const clearAll = useCallback(() => setDraft((d) => Object.fromEntries(Object.entries(d).filter(([f]) => daBarra(f)))), []);

  return {
    sections,
    draft,
    isLoadingDefs: defsQuery.isPending,
    total: previewQuery.data?.total,
    filterCount,
    isSelected,
    toggle,
    preview,
    clearAll,
  };
}
