import axios, { AxiosError, InternalAxiosRequestConfig } from 'axios';

import { clearSession, getAccessToken, getRefreshToken, setAccessToken } from '@/lib/session';
import { lerHeaderPreco } from '@/lib/precoVisivel';
import { serializeParams } from '@/services/serializeParams';

/** Origem do Laravel (`api/`): serve a API JSON (`/api/...`) e o site (páginas públicas). */
export const baseURL = process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000';

const defaultConfig = {
  baseURL,
  timeout: 10000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  paramsSerializer: { serialize: serializeParams },
};

export const rawApi = axios.create(defaultConfig);
export const api = axios.create(defaultConfig);

// Cadastro com aprovação: cada resposta diz se o preço sai para quem pediu (lib/precoVisivel). Só o `api`:
// o `rawApi` (login, cadastro, refresh) responde com o header resolvido antes de autenticar (visitante).
api.interceptors.response.use((response) => {
  lerHeaderPreco(response.headers);
  return response;
});

/** Status 4xx transitórios: o refresh pode funcionar na próxima tentativa, então não deslogam. */
const TRANSIENT_STATUSES = [408, 429];

let refreshPromise: Promise<string | null> | null = null;

async function refreshAccessToken() {
  const refreshToken = await getRefreshToken();

  if (!refreshToken) {
    await clearSession();
    return null;
  }

  if (!refreshPromise) {
    refreshPromise = rawApi
      .post<{ token: string }>(
        '/api/clientes/sessoes/atualizacoes',
        {},
        {
          headers: {
            Authorization: `Bearer ${refreshToken}`,
          },
        },
      )
      .then(async (response) => {
        await setAccessToken(response.data.token);
        return response.data.token;
      })
      .catch(async (error: AxiosError) => {
        // Só o servidor recusando o refresh (4xx definitivo) encerra a sessão; rede/timeout/5xx
        // e os status transitórios não deslogam.
        const status = error.response?.status;
        if (status && status >= 400 && status < 500 && !TRANSIENT_STATUSES.includes(status)) {
          await clearSession();
        }
        return null;
      })
      .finally(() => {
        refreshPromise = null;
      });
  }

  return refreshPromise;
}

api.interceptors.request.use(async (config: InternalAxiosRequestConfig) => {
  const token = await getAccessToken();

  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  return config;
});

api.interceptors.response.use(
  (response) => response,
  async (error: AxiosError<{ message?: string }>) => {
    const originalRequest = error.config as InternalAxiosRequestConfig & { _retry?: boolean };
    const status = error.response?.status;

    // Sem token na request (convidado) o 401 é de rota protegida, não sessão expirada:
    // refresh/clearSession apagariam carrinho, favoritos e buscas do convidado.
    const sentToken = String(originalRequest?.headers?.Authorization ?? '').replace('Bearer ', '');

    if (status === 401 && sentToken && originalRequest && !originalRequest._retry) {
      originalRequest._retry = true;
      // Se outro refresh já trocou o token depois que esta request saiu, reenvia com o salvo.
      const savedToken = await getAccessToken();
      const nextToken = savedToken && savedToken !== sentToken ? savedToken : await refreshAccessToken();

      if (nextToken) {
        originalRequest.headers.Authorization = `Bearer ${nextToken}`;
        return api.request(originalRequest);
      }
    }

    const message =
      error.response?.data?.message ?? error.message ?? 'Unexpected API error';

    return Promise.reject(new Error(message));
  },
);
