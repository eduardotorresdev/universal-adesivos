import { useQuery } from '@tanstack/react-query';

import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { getArvores } from '@/modules/catalog/services/produtos';

/** Árvore do cliente. `data === null` = servidor sem a árvore → catálogo por filtros (comportamento atual). */
export function useArvoreQuery() {
  return useQuery({ queryKey: catalogKeys.arvore, queryFn: getArvores, staleTime: 1000 * 60 * 5 });
}
