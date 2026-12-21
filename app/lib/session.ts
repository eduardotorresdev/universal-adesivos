import { clearCartBuffer } from '@/lib/cartStorage';
import { clearRecentsValue } from '@/lib/recentSearchesStorage';
import {
  readProfile,
  readTokens,
  removeProfile,
  removeTokens,
  writeAccessToken,
  writeProfile,
  writeTokens,
} from '@/lib/sessionStorage';
import { ClienteSession } from '@/types/auth';

const clearedListeners = new Set<() => void>();

/** Avisa quando a sessão é limpa fora do fluxo de logout da UI (ex.: refresh recusado). */
export function onSessionCleared(listener: () => void) {
  clearedListeners.add(listener);
  return () => {
    clearedListeners.delete(listener);
  };
}

const refreshedListeners = new Set<() => void>();

/**
 * Avisa quando o access token é renovado. Rotas públicas (facetas, barras) respondem como anônimo a um
 * token vencido, sem 401: o que foi buscado antes do refresh precisa ser refeito com o token novo.
 */
export function onSessionRefreshed(listener: () => void) {
  refreshedListeners.add(listener);
  return () => {
    refreshedListeners.delete(listener);
  };
}

let sessionCache: ClienteSession | null | undefined;

async function ensureLoaded() {
  if (sessionCache !== undefined) {
    return sessionCache;
  }

  // A sessão só é válida com perfil **e** tokens; qualquer um faltando = sem sessão.
  const [profile, tokens] = await Promise.all([readProfile(), readTokens()]);

  sessionCache =
    profile && tokens
      ? { user: profile, token: tokens.token, refreshToken: tokens.refreshToken }
      : null;

  return sessionCache;
}

export async function getSession() {
  return ensureLoaded();
}

export async function setSession(session: ClienteSession) {
  sessionCache = session;
  await Promise.all([
    writeProfile(session.user),
    writeTokens({ token: session.token, refreshToken: session.refreshToken }),
  ]);
}

/**
 * Atualiza só o perfil da sessão (após editar a Conta), mantendo tokens intactos.
 * No-op se não houver sessão ativa.
 */
export async function updateSessionUser(user: ClienteSession['user']) {
  const session = await ensureLoaded();

  if (!session) {
    return;
  }

  sessionCache = { ...session, user };
  await writeProfile(user);
}

export async function clearSession() {
  sessionCache = null;
  await Promise.all([removeProfile(), removeTokens(), clearRecentsValue(), clearCartBuffer()]);
  clearedListeners.forEach((listener) => listener());
}

export async function getAccessToken() {
  const session = await ensureLoaded();
  return session?.token ?? null;
}

export async function getRefreshToken() {
  const session = await ensureLoaded();
  return session?.refreshToken ?? null;
}

export async function setAccessToken(token: string) {
  const session = await ensureLoaded();

  if (!session) {
    return;
  }

  // Só o access token muda — perfil e refresh token ficam intactos no storage.
  sessionCache = { ...session, token };
  await writeAccessToken(token);
  refreshedListeners.forEach((listener) => listener());
}
