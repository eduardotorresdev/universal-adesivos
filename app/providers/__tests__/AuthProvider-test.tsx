import React from 'react';
import { act, renderHook, waitFor } from '@testing-library/react-native';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';

import { AuthProvider, useAuth } from '@/providers/AuthProvider';
import { lerHeaderPreco } from '@/lib/precoVisivel';
import { ClienteProfile } from '@/types/customer';
import { ClienteSession } from '@/types/auth';

// O provider só guarda estado + status: a hidratação vem de `getSession` e as
// mutations de `hooks/useAuth`. Mockamos as duas fronteiras.
const mockGetSession = jest.fn();
let mockClearedListener: (() => void) | null = null;
jest.mock('@/lib/session', () => ({
  getSession: () => mockGetSession(),
  onSessionCleared: (listener: () => void) => {
    mockClearedListener = listener;
    return () => {};
  },
  onSessionRefreshed: () => () => {},
}));

const mockLoginMutate = jest.fn();
const mockLogoutMutate = jest.fn();
const mockLoginSocialMutate = jest.fn();
const mockExcluirContaMutate = jest.fn();
const mockCadastrarMutate = jest.fn();
jest.mock('@/hooks/useAuth', () => ({
  useLoginCliente: () => ({ mutateAsync: (...args: unknown[]) => mockLoginMutate(...args) }),
  useLoginClienteSocial: () => ({ mutateAsync: (...args: unknown[]) => mockLoginSocialMutate(...args) }),
  useCadastrarCliente: () => ({ mutateAsync: (...args: unknown[]) => mockCadastrarMutate(...args) }),
  useLogoutCliente: () => ({ mutateAsync: (...args: unknown[]) => mockLogoutMutate(...args) }),
  useExcluirContaCliente: () => ({ mutateAsync: (...args: unknown[]) => mockExcluirContaMutate(...args) }),
}));

// Merge/reset de favoritos é exercido no teste do módulo favorites; aqui só
// confirmamos que o provider os dispara sem acoplar o estado de sessão a eles.
const mockMergeFavorites = jest.fn().mockResolvedValue(undefined);
const mockResetFavorites = jest.fn().mockResolvedValue(undefined);
jest.mock('@/modules/favorites/logic/merge', () => ({
  useFavoritesMerge: () => mockMergeFavorites,
  useFavoritesReset: () => mockResetFavorites,
}));

const cliente: ClienteProfile = {
  id: 1,
  nome: 'Cliente Teste',
  nome_curto: 'Cliente',
  email: 'cliente@example.test',
};

const session: ClienteSession = {
  user: cliente,
  token: 'access-token-1',
  refreshToken: 'refresh-token-1',
};

let queryClient: QueryClient;
const wrapper = ({ children }: { children: React.ReactNode }) => (
  <QueryClientProvider client={queryClient}>
    <AuthProvider>{children}</AuthProvider>
  </QueryClientProvider>
);

// #89: o que o servidor filtra por Cliente (exclusivos do Segmento) não pode sobreviver à troca de sessão.
const CHAVES_DO_CLIENTE = [
  ['catalog', 'arvore'],
  ['catalog', 'produtos', { page: 1 }],
  ['product', 'detail', 765],
  ['produtos', 765],
  ['search', 'produtos', { q: 'faixa' }],
  ['recommendations', '1,2'],
];

function popularCache() {
  CHAVES_DO_CLIENTE.forEach((key) => queryClient.setQueryData(key, { visao: 'cliente anterior' }));
  queryClient.setQueryData(['atendimento', 'canais'], ['whatsapp']);
}

function expectCacheDoClienteDescartado() {
  CHAVES_DO_CLIENTE.forEach((key) => expect(queryClient.getQueryData(key)).toBeUndefined());
  // O que não depende do Cliente fica.
  expect(queryClient.getQueryData(['atendimento', 'canais'])).toEqual(['whatsapp']);
}

beforeEach(() => {
  queryClient = criarQueryClientDeTeste();
  mockGetSession.mockReset();
  mockLoginMutate.mockReset();
  mockLogoutMutate.mockReset();
  mockLoginSocialMutate.mockReset();
  mockExcluirContaMutate.mockReset();
  mockMergeFavorites.mockClear();
  mockResetFavorites.mockClear();
});

// Sem isso os timers de gc do QueryClient seguram o processo do jest aberto.
afterEach(() => queryClient.clear());

describe('AuthProvider', () => {
  it('hidrata como autenticado quando há sessão persistida no boot', async () => {
    mockGetSession.mockResolvedValue(session);

    const { result } = renderHook(() => useAuth(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('authenticated'));
    expect(result.current.cliente).toEqual(cliente);
    expect(result.current.isAuthenticated).toBe(true);
  });

  it('hidrata como guest quando não há sessão persistida', async () => {
    mockGetSession.mockResolvedValue(null);

    const { result } = renderHook(() => useAuth(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('guest'));
    expect(result.current.cliente).toBeNull();
    expect(result.current.isAuthenticated).toBe(false);
  });

  it('cai para guest quando a leitura da sessão falha no boot', async () => {
    mockGetSession.mockRejectedValue(new Error('storage indisponível'));

    const { result } = renderHook(() => useAuth(), { wrapper });

    await waitFor(() => expect(result.current.status).toBe('guest'));
    expect(result.current.cliente).toBeNull();
    expect(result.current.isAuthenticated).toBe(false);
  });

  it('login bem-sucedido popula o cliente e marca autenticado', async () => {
    mockGetSession.mockResolvedValue(null);
    mockLoginMutate.mockResolvedValue(session);

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('guest'));

    await act(async () => {
      await result.current.login({ email: cliente.email, senha: 'password' });
    });

    expect(mockLoginMutate).toHaveBeenCalledWith({ email: cliente.email, senha: 'password' });
    expect(result.current.cliente).toEqual(cliente);
    expect(result.current.isAuthenticated).toBe(true);
    // Buffer do convidado é mesclado na lista do Cliente no login.
    expect(mockMergeFavorites).toHaveBeenCalledTimes(1);
  });

  it('login social com Conta social: abre a sessão e mescla favoritos', async () => {
    mockGetSession.mockResolvedValue(null);
    mockLoginSocialMutate.mockResolvedValue({ status: 'sessao', session });

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('guest'));

    let retorno;
    await act(async () => {
      retorno = await result.current.loginSocial({ provedor: 'google', id_token: 'jwt' });
    });

    expect(retorno).toEqual({ status: 'sessao', session });
    expect(result.current.cliente).toEqual(cliente);
    expect(result.current.isAuthenticated).toBe(true);
    expect(mockMergeFavorites).toHaveBeenCalledTimes(1);
  });

  it('login social no 1º uso (confirmação pendente): segue guest', async () => {
    mockGetSession.mockResolvedValue(null);
    const pendente = { status: 'confirmacao_pendente', message: 'Se houver uma conta…' };
    mockLoginSocialMutate.mockResolvedValue(pendente);

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('guest'));

    let retorno;
    await act(async () => {
      retorno = await result.current.loginSocial({ provedor: 'google', id_token: 'jwt' });
    });

    expect(retorno).toEqual(pendente);
    expect(result.current.status).toBe('guest');
    expect(result.current.cliente).toBeNull();
    expect(mockMergeFavorites).not.toHaveBeenCalled();
  });

  it('logout limpa o estado mesmo se a mutation falhar (finally)', async () => {
    mockGetSession.mockResolvedValue(session);
    mockLogoutMutate.mockRejectedValue(new Error('rede caiu'));

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('authenticated'));

    await act(async () => {
      await expect(result.current.logout()).rejects.toThrow('rede caiu');
    });

    expect(result.current.cliente).toBeNull();
    expect(result.current.status).toBe('guest');
    expect(result.current.isAuthenticated).toBe(false);
    // Buffer recomeça vazio mesmo quando a revogação no servidor falha.
    expect(mockResetFavorites).toHaveBeenCalledTimes(1);
  });

  it('excluirConta: exclui na API e encerra a sessão local sem passar pelo logout', async () => {
    mockGetSession.mockResolvedValue(session);
    mockExcluirContaMutate.mockResolvedValue({ message: 'Conta excluída.' });

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('authenticated'));

    await act(async () => {
      await result.current.excluirConta();
    });

    expect(mockExcluirContaMutate).toHaveBeenCalledTimes(1);
    // Tokens já revogados pela API: não há DELETE de sessão (logout) depois.
    expect(mockLogoutMutate).not.toHaveBeenCalled();
    expect(result.current.cliente).toBeNull();
    expect(result.current.status).toBe('guest');
    expect(mockResetFavorites).toHaveBeenCalledTimes(1);
  });

  it('excluirConta com falha na API: propaga o erro e mantém a sessão', async () => {
    mockGetSession.mockResolvedValue(session);
    mockExcluirContaMutate.mockRejectedValue(new Error('Erro no servidor'));

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('authenticated'));

    await act(async () => {
      await expect(result.current.excluirConta()).rejects.toThrow('Erro no servidor');
    });

    expect(result.current.cliente).toEqual(cliente);
    expect(result.current.isAuthenticated).toBe(true);
    expect(mockResetFavorites).not.toHaveBeenCalled();
  });

  it('sessão limpa pelo cliente HTTP vira visitante e reseta favoritos', async () => {
    mockGetSession.mockResolvedValue(session);

    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.isAuthenticated).toBe(true));

    act(() => mockClearedListener?.());

    expect(result.current.isAuthenticated).toBe(false);
    expect(result.current.status).toBe('guest');
    expect(mockResetFavorites).toHaveBeenCalledTimes(1);
  });

  describe('descarta o cache do catálogo ao trocar de sessão (#89)', () => {
    it('quando a sessão é encerrada à força pelo cliente HTTP', async () => {
      mockGetSession.mockResolvedValue(session);
      const { result } = renderHook(() => useAuth(), { wrapper });
      await waitFor(() => expect(result.current.isAuthenticated).toBe(true));
      popularCache();

      act(() => mockClearedListener?.());

      expectCacheDoClienteDescartado();
    });

    it('no logout', async () => {
      mockGetSession.mockResolvedValue(session);
      mockLogoutMutate.mockResolvedValue(undefined);
      const { result } = renderHook(() => useAuth(), { wrapper });
      await waitFor(() => expect(result.current.isAuthenticated).toBe(true));
      popularCache();

      await act(async () => {
        await result.current.logout();
      });

      expectCacheDoClienteDescartado();
    });

    it('na exclusão da conta', async () => {
      mockGetSession.mockResolvedValue(session);
      mockExcluirContaMutate.mockResolvedValue({ message: 'Conta excluída.' });
      const { result } = renderHook(() => useAuth(), { wrapper });
      await waitFor(() => expect(result.current.isAuthenticated).toBe(true));
      popularCache();

      await act(async () => {
        await result.current.excluirConta();
      });

      expectCacheDoClienteDescartado();
    });

    it('no login (a visão de visitante não serve ao Cliente)', async () => {
      mockGetSession.mockResolvedValue(null);
      mockLoginMutate.mockResolvedValue(session);
      const { result } = renderHook(() => useAuth(), { wrapper });
      await waitFor(() => expect(result.current.status).toBe('guest'));
      popularCache();

      await act(async () => {
        await result.current.login({ email: cliente.email, senha: 'password' });
      });

      expectCacheDoClienteDescartado();
    });

    it('quando o preço passa a sair ou some (cadastro aprovado, trava ligada)', async () => {
      mockGetSession.mockResolvedValue(null);
      const { result } = renderHook(() => useAuth(), { wrapper });
      await waitFor(() => expect(result.current.status).toBe('guest'));
      popularCache();

      act(() => lerHeaderPreco({ 'x-preco-visivel': '0' }));

      expectCacheDoClienteDescartado();
      act(() => lerHeaderPreco({ 'x-preco-visivel': '1' }));
    });
  });

  it('cadastro da loja: entra na hora (pendente), como o login', async () => {
    mockGetSession.mockResolvedValue(null);
    mockCadastrarMutate.mockResolvedValue(session);
    const { result } = renderHook(() => useAuth(), { wrapper });
    await waitFor(() => expect(result.current.status).toBe('guest'));

    await act(async () => {
      await result.current.cadastrar({
        nome_loja: 'Loja', cpf_cnpj: '52998224725', nome: 'Nina', whatsapp: '99900000000', cidade_id: 1, email: cliente.email, senha: 'segredo1',
      });
    });

    expect(result.current.status).toBe('authenticated');
    expect(result.current.cliente).toEqual(cliente);
  });
});
