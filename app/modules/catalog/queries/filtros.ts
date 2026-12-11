import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { getFiltros, getFiltrosPreview } from '@/modules/catalog/services/filtros';
import type { FiltrosPreviewParams } from '@/types/catalog';

/** Definições de filtro (taxonomia). Opções dependem do catálogo vivo: revalida em até 5 min. */
export function useFiltrosQuery() {
  return useQuery({
    queryKey: catalogKeys.filtros,
    queryFn: getFiltros,
    staleTime: 1000 * 60 * 5,
  });
}

/**
 * Preview ao vivo do drawer: total + contagem/disabled por opção dada a seleção
 * atual. `enabled` só liga com o drawer aberto; `keepPreviousData` evita piscar
 * o total enquanto o debounced refetcha.
 */
export function useFiltrosPreviewQuery(params: FiltrosPreviewParams, enabled: boolean) {
  return useQuery({
    queryKey: catalogKeys.filtrosPreview(params),
    queryFn: () => getFiltrosPreview(params),
    enabled,
    placeholderData: keepPreviousData,
  });
}
