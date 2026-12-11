/**
 * Sessão real do Cliente (e-mail/senha ou login social). Hidrata de `lib/session` no boot e expõe
 * `cliente`/`isAuthenticated`/`login`/`logout`/`excluirConta` para a árvore. Reusa as mutations de
 * `hooks/useAuth` (que sincronizam o cache do React Query) — aqui só guardamos o
 * estado do cliente logado e o status de hidratação.
 *
 * Precisa estar **dentro** do QueryProvider (usa React Query).
 */
import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';

import {
  useExcluirContaCliente,
  useLoginCliente,
  useLoginClienteSocial,
  useLogoutCliente,
} from '@/hooks/useAuth';
import { getSession, onSessionCleared, updateSessionUser } from '@/lib/session';
import { useFavoritesMerge, useFavoritesReset } from '@/modules/favorites/logic/merge';
import { ClienteSession, LoginInput, LoginSocialInput, LoginSocialResult } from '@/types/auth';
import { ClienteProfile } from '@/types/customer';

type AuthStatus = 'loading' | 'authenticated' | 'guest';

type AuthState = {
  cliente: ClienteProfile | null;
  status: AuthStatus;
  isAuthenticated: boolean;
  login: (input: LoginInput) => Promise<void>;
  /** Login social: só abre sessão se a Conta social já existe (senão, confirmação por e-mail). */
  loginSocial: (input: LoginSocialInput) => Promise<LoginSocialResult>;
  logout: () => Promise<void>;
  /**
   * Exclui a conta na API e encerra a sessão local como o logout, sem chamar o
   * `DELETE` de sessões (a API já revogou todos os tokens). Falha da API propaga e
   * mantém a sessão intacta.
   */
  excluirConta: () => Promise<void>;
  /** Reflete um perfil recém-editado no estado + storage (sem tocar tokens). */
  updateCliente: (cliente: ClienteProfile) => Promise<void>;
};

const Ctx = createContext<AuthState | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [cliente, setCliente] = useState<ClienteProfile | null>(null);
  const [status, setStatus] = useState<AuthStatus>('loading');

  const loginMutation = useLoginCliente();
  const loginSocialMutation = useLoginClienteSocial();
  const logoutMutation = useLogoutCliente();
  const excluirContaMutation = useExcluirContaCliente();
  const mergeFavorites = useFavoritesMerge();
  const resetFavorites = useFavoritesReset();
  const resetFavoritesRef = useRef(resetFavorites);
  resetFavoritesRef.current = resetFavorites;

  // Boot: hidrata a sessão persistida (cold start).
  useEffect(() => {
    let active = true;

    getSession()
      .then((session) => {
        if (!active) return;
        setCliente(session?.user ?? null);
        setStatus(session ? 'authenticated' : 'guest');
      })
      .catch(() => {
        if (!active) return;
        setCliente(null);
        setStatus('guest');
      });

    return () => {
      active = false;
    };
  }, []);

  // Sessão limpa pelo cliente HTTP (refresh recusado): a UI vira visitante sem reabrir o app.
  useEffect(
    () =>
      onSessionCleared(() => {
        setCliente(null);
        setStatus('guest');
        // Mesma limpeza de `sair()`: a lista de favoritos do Cliente não vaza ao visitante.
        resetFavoritesRef.current().catch(() => {});
      }),
    [],
  );

  const entrar = useCallback(
    async (session: ClienteSession) => {
      setCliente(session.user);
      setStatus('authenticated');
      // Funde o buffer do convidado na lista do Cliente e zera o buffer.
      await mergeFavorites();
    },
    [mergeFavorites],
  );

  const login = useCallback(
    async (input: LoginInput) => {
      await entrar(await loginMutation.mutateAsync(input));
    },
    [loginMutation, entrar],
  );

  const loginSocial = useCallback(
    async (input: LoginSocialInput) => {
      const result = await loginSocialMutation.mutateAsync(input);
      if (result.status === 'sessao') await entrar(result.session);
      return result;
    },
    [loginSocialMutation, entrar],
  );

  const sair = useCallback(async () => {
    setCliente(null);
    setStatus('guest');
    // Buffer recomeça vazio; lista do Cliente sai do cache (não vaza p/ guest).
    await resetFavorites();
  }, [resetFavorites]);

  const logout = useCallback(async () => {
    try {
      await logoutMutation.mutateAsync();
    } finally {
      // `logoutCliente` já limpa a sessão local mesmo se o servidor falhar.
      await sair();
    }
  }, [logoutMutation, sair]);

  const excluirConta = useCallback(async () => {
    // Sem `finally`: se a API falhar, a conta segue existindo e a sessão também.
    await excluirContaMutation.mutateAsync();
    await sair();
  }, [excluirContaMutation, sair]);

  const updateCliente = useCallback(async (next: ClienteProfile) => {
    setCliente(next);
    await updateSessionUser(next);
  }, []);

  const value = useMemo<AuthState>(
    () => ({
      cliente,
      status,
      isAuthenticated: status === 'authenticated' && cliente !== null,
      login,
      loginSocial,
      logout,
      excluirConta,
      updateCliente,
    }),
    [cliente, status, login, loginSocial, logout, excluirConta, updateCliente],
  );

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useAuth() {
  const ctx = useContext(Ctx);
  if (!ctx) throw new Error('useAuth must be used within AuthProvider');
  return ctx;
}
