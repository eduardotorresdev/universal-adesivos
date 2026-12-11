import { useQuery } from '@tanstack/react-query';

import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { getCategorias } from '@/modules/catalog/services/categorias';

/** Lista de categorias ativas. Taxonomia estável → cache agressivo. */
export function useCategoriasQuery() {
  return useQuery({
    queryKey: catalogKeys.categorias,
    queryFn: getCategorias,
    staleTime: 1000 * 60 * 5,
  });
}
