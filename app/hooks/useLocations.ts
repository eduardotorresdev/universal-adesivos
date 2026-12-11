import { useQuery } from '@tanstack/react-query';

import { queryKeys } from '@/lib/queryKeys';
import { getCepEndereco, getCidades, getEstados } from '@/services/locations';

export function useEstados() {
  return useQuery({
    queryKey: queryKeys.estados,
    queryFn: getEstados,
  });
}

export function useCidades(estadoId?: number) {
  return useQuery({
    queryKey: queryKeys.cidades(estadoId ?? 0),
    queryFn: () => getCidades(estadoId as number),
    enabled: typeof estadoId === 'number' && estadoId > 0,
  });
}

export function useCep(cep?: string) {
  return useQuery({
    queryKey: queryKeys.cep(cep ?? ''),
    queryFn: () => getCepEndereco(cep as string),
    enabled: typeof cep === 'string' && cep.length >= 8,
  });
}
