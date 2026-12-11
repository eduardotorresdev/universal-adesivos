import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { queryKeys } from '@/lib/queryKeys';
import { alterarSenhaCliente, getClienteMe, updateClienteMe } from '@/services/customer';

export function useClienteMe(enabled = true) {
  return useQuery({
    queryKey: queryKeys.clienteMe,
    queryFn: getClienteMe,
    enabled,
  });
}

export function useAtualizarClienteMe() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: updateClienteMe,
    onSuccess: async (profile) => {
      queryClient.setQueryData(queryKeys.clienteMe, profile);
    },
  });
}

export function useAlterarSenhaCliente() {
  return useMutation({
    mutationFn: alterarSenhaCliente,
  });
}
