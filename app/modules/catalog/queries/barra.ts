import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { getBarras } from '@/modules/catalog/services/produtos';
import type { FiltrosPreviewParams } from '@/types/catalog';

/** Barra Marca › Modelo › Ano da listagem. `data === null` = servidor sem a barra. Mantém a anterior enquanto recarrega. */
export function useBarraQuery(params: FiltrosPreviewParams, enabled: boolean) {
  return useQuery({ queryKey: catalogKeys.barra(params), queryFn: () => getBarras(params), enabled, placeholderData: keepPreviousData });
}
