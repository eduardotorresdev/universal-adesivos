/**
 * Bug de prod (vc 20 / iOS 9): o app abre com o access token vencido e busca as facetas antes do
 * refresh. Rota pública responde como anônimo (sem 401), então a categoria exclusiva do Segmento
 * não vem, e nada refazia a busca depois do refresh. Aqui: lib/session, api e AuthProvider reais;
 * só o storage e a rede são falsos.
 */
import React from 'react';
import { renderHook, waitFor } from '@testing-library/react-native';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';

import { useFiltrosQuery } from '@/modules/catalog/queries/filtros';
import { AuthProvider } from '@/providers/AuthProvider';
import { api, rawApi } from '@/services/api';

jest.mock('@/lib/sessionStorage', () => ({
  readProfile: async () => ({ id: 13, nome: 'Lojista Teste', nome_curto: 'Lojista', email: 'lojista@example.test' }),
  readTokens: async () => ({ token: 'vencido', refreshToken: 'refresh' }),
  writeAccessToken: async () => {},
  writeProfile: async () => {},
  writeTokens: async () => {},
  removeProfile: async () => {},
  removeTokens: async () => {},
}));
jest.mock('@/hooks/useAuth', () => ({
  useLoginCliente: () => ({ mutateAsync: jest.fn() }),
  useLoginClienteSocial: () => ({ mutateAsync: jest.fn() }),
  useCadastrarCliente: () => ({ mutateAsync: jest.fn() }),
  useLogoutCliente: () => ({ mutateAsync: jest.fn() }),
  useExcluirContaCliente: () => ({ mutateAsync: jest.fn() }),
}));
jest.mock('@/modules/favorites/logic/merge', () => ({
  useFavoritesMerge: () => async () => {},
  useFavoritesReset: () => async () => {},
}));

const opcao = (id: number, label: string) => ({ id, slug: label.toLowerCase(), label });
const facetas = (exclusivo: boolean) => [
  {
    id: 1,
    slug: 'tipo_produto',
    label: 'Tipo',
    tipo: 'tipo_produto',
    render_type: 'default',
    groups: [],
    options: [opcao(10, 'Adesivos'), ...(exclusivo ? [opcao(99, 'Kit Faixas Adesivas')] : [])],
  },
];

const ok = (config: any, data: unknown) => ({ data, status: 200, statusText: 'OK', headers: {}, config });

it('token vencido: facetas sem o exclusivo; depois do refresh, refaz e traz o exclusivo', async () => {
  api.defaults.adapter = async (config: any) => {
    const token = String(config.headers.Authorization ?? '');
    if (config.url === '/api/categorias/facetas') {
      // Rota pública: token vencido não dá 401, só não identifica o Cliente.
      return ok(config, { data: facetas(token === 'Bearer novo') });
    }
    if (token !== 'Bearer novo') {
      return Promise.reject(Object.assign(new Error('401'), { config, response: { status: 401, data: {} } }));
    }
    return ok(config, { data: [] });
  };
  rawApi.defaults.adapter = async (config: any) => ok(config, { token: 'novo' });

  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const wrapper = ({ children }: { children: React.ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>{children}</AuthProvider>
    </QueryClientProvider>
  );
  const labels = (r: { current: ReturnType<typeof useFiltrosQuery> }) =>
    r.current.data?.[0].options.map((o) => o.label);

  const { result } = renderHook(() => useFiltrosQuery(), { wrapper });
  await waitFor(() => expect(labels(result)).toEqual(['Adesivos']));

  // Uma rota protegida (carrinho) recebe 401 e dispara o refresh.
  await api.get('/api/carrinhos');

  await waitFor(() => expect(labels(result)).toEqual(['Adesivos', 'Kit Faixas Adesivas']));
});
