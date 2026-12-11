import { useQuery } from '@tanstack/react-query';

import { getCanaisAtendimento } from '../services/atendimento';

export const atendimentoKeys = {
  canais: ['atendimentos', 'canais'] as const,
};

export function useCanaisAtendimento() {
  return useQuery({
    queryKey: atendimentoKeys.canais,
    queryFn: getCanaisAtendimento,
    staleTime: 1000 * 60 * 60, // canais mudam raramente
  });
}
