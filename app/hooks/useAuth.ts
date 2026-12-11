import { useMutation, useQueryClient } from '@tanstack/react-query';

import { clearCartBuffer, clearGuestCupom, readCartBuffer, readGuestCupom } from '@/lib/cartStorage';
import { queryKeys } from '@/lib/queryKeys';
import { bufferToSyncItens, cartKeys, syncCart } from '@/modules/cart';
import { ordersKeys } from '@/modules/orders';
import { catalogKeys } from '@/modules/catalog/queries/catalogKeys';
import { excluirConta } from '@/services/customer';
import {
  atualizarSenha,
  loginCliente,
  loginClienteSocial,
  logoutCliente,
  recuperarSenha,
} from '@/services/auth';
import { ClienteSession } from '@/types/auth';

/**
 * Ponto único pós-criação de sessão (e-mail/senha ou social): funde o buffer do
 * convidado no carrinho do Cliente e zera o buffer, espelhando o merge de Favoritos.
 * Falha do merge não derruba o login.
 */
function useAposCriarSessao() {
  const queryClient = useQueryClient();

  return async (session: ClienteSession) => {
    queryClient.setQueryData(queryKeys.clienteMe, session.user);

    try {
      const [buffer, cupomCodigo] = await Promise.all([readCartBuffer(), readGuestCupom()]);
      // Migra também o cupom do convidado: o servidor revalida na fusão e
      // auto-heala (some se inválido para a identidade). Ver ADR 0010.
      if (buffer.length || cupomCodigo) {
        await syncCart({
          itens: bufferToSyncItens(buffer),
          ...(cupomCodigo ? { cupom_codigo: cupomCodigo } : {}),
        });
      }
      await Promise.all([clearCartBuffer(), clearGuestCupom()]);
    } catch {
      // merge é best-effort — o carrinho do servidor segue como fonte da verdade.
    }

    await Promise.all([
      queryClient.invalidateQueries({ queryKey: cartKeys.all }),
      queryClient.invalidateQueries({ queryKey: ordersKeys.all }),
      // Catálogo (filtros, árvore, produtos) depende do Cliente (produto exclusivo de Segmento, #181).
      queryClient.invalidateQueries({ queryKey: catalogKeys.all }),
    ]);
  };
}

export function useLoginCliente() {
  const aposCriarSessao = useAposCriarSessao();

  return useMutation({
    mutationFn: loginCliente,
    onSuccess: aposCriarSessao,
  });
}

export function useLoginClienteSocial() {
  const aposCriarSessao = useAposCriarSessao();

  return useMutation({
    mutationFn: loginClienteSocial,
    onSuccess: async (result) => {
      if (result.status === 'sessao') await aposCriarSessao(result.session);
    },
  });
}

/**
 * Ponto único pós-fim de sessão (logout ou exclusão de conta): o buffer recomeça
 * vazio (não copia do servidor) e os caches do Cliente somem — o convidado vê um
 * carrinho zerado e nada do perfil/pedidos anteriores.
 */
function useAposEncerrarSessao() {
  const queryClient = useQueryClient();

  return async () => {
    await Promise.all([clearCartBuffer(), clearGuestCupom()]);
    await queryClient.removeQueries({ queryKey: queryKeys.clienteMe });
    await queryClient.removeQueries({ queryKey: ordersKeys.all });
    await queryClient.removeQueries({ queryKey: cartKeys.all });
    await queryClient.invalidateQueries({ queryKey: catalogKeys.all });
  };
}

export function useLogoutCliente() {
  const aposEncerrarSessao = useAposEncerrarSessao();

  return useMutation({
    mutationFn: logoutCliente,
    onSuccess: aposEncerrarSessao,
  });
}

/** Exclusão de conta: mesma limpeza local do logout, sem revogar no servidor (a API já revogou). */
export function useExcluirContaCliente() {
  const aposEncerrarSessao = useAposEncerrarSessao();

  return useMutation({
    mutationFn: excluirConta,
    onSuccess: aposEncerrarSessao,
  });
}

export function useRecuperarSenha() {
  return useMutation({
    mutationFn: recuperarSenha,
  });
}

export function useAtualizarSenha() {
  return useMutation({
    mutationFn: atualizarSenha,
  });
}
