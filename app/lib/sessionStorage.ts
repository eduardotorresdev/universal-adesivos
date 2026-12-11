import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { ClienteProfile } from '@/types/customer';

/**
 * Persistência da sessão dividida em duas camadas:
 * - **tokens** (access + refresh): cifrados em `expo-secure-store` no nativo. SecureStore
 *   não suporta web, então no web caímos para `localStorage`. As chaves do SecureStore só
 *   aceitam `[A-Za-z0-9._-]`, por isso usam `_` (não `:`).
 * - **perfil** (`ClienteProfile`, não-sensível): `AsyncStorage` no nativo / `localStorage` no web.
 */
const PROFILE_KEY = 'ua:cliente:profile';
const ACCESS_TOKEN_KEY = 'ua_cliente_access_token';
const REFRESH_TOKEN_KEY = 'ua_cliente_refresh_token';

// iOS: legível com o aparelho bloqueado após o 1º desbloqueio (push/boot em background não
// perde a sessão). Itens já gravados (WHEN_UNLOCKED) continuam legíveis, mas mantêm a
// acessibilidade antiga: só logins novos ganham AFTER_FIRST_UNLOCK (sem migração).
const SECURE_OPTIONS = { keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK };

const isWeb = Platform.OS === 'web' && typeof window !== 'undefined';

export type SessionTokens = {
  token: string;
  refreshToken: string;
};

// --- tokens (SecureStore / localStorage no web) ---

async function readSecureItem(key: string) {
  if (isWeb) {
    return window.localStorage.getItem(key);
  }
  return SecureStore.getItemAsync(key, SECURE_OPTIONS);
}

async function writeSecureItem(key: string, value: string) {
  if (isWeb) {
    window.localStorage.setItem(key, value);
    return;
  }
  await SecureStore.setItemAsync(key, value, SECURE_OPTIONS);
}

async function deleteSecureItem(key: string) {
  if (isWeb) {
    window.localStorage.removeItem(key);
    return;
  }
  await SecureStore.deleteItemAsync(key, SECURE_OPTIONS);
}

export async function readTokens(): Promise<SessionTokens | null> {
  const [token, refreshToken] = await Promise.all([
    readSecureItem(ACCESS_TOKEN_KEY),
    readSecureItem(REFRESH_TOKEN_KEY),
  ]);

  if (!token || !refreshToken) {
    return null;
  }

  return { token, refreshToken };
}

export async function writeTokens(tokens: SessionTokens): Promise<void> {
  await Promise.all([
    writeSecureItem(ACCESS_TOKEN_KEY, tokens.token),
    writeSecureItem(REFRESH_TOKEN_KEY, tokens.refreshToken),
  ]);
}

export async function writeAccessToken(token: string): Promise<void> {
  await writeSecureItem(ACCESS_TOKEN_KEY, token);
}

export async function removeTokens(): Promise<void> {
  await Promise.all([deleteSecureItem(ACCESS_TOKEN_KEY), deleteSecureItem(REFRESH_TOKEN_KEY)]);
}

// --- perfil (AsyncStorage / localStorage no web) ---

export async function readProfile(): Promise<ClienteProfile | null> {
  const raw = isWeb
    ? window.localStorage.getItem(PROFILE_KEY)
    : await AsyncStorage.getItem(PROFILE_KEY);

  if (!raw) {
    return null;
  }

  try {
    return JSON.parse(raw) as ClienteProfile;
  } catch {
    return null;
  }
}

export async function writeProfile(profile: ClienteProfile): Promise<void> {
  const raw = JSON.stringify(profile);

  if (isWeb) {
    window.localStorage.setItem(PROFILE_KEY, raw);
    return;
  }

  await AsyncStorage.setItem(PROFILE_KEY, raw);
}

export async function removeProfile(): Promise<void> {
  if (isWeb) {
    window.localStorage.removeItem(PROFILE_KEY);
    return;
  }

  await AsyncStorage.removeItem(PROFILE_KEY);
}
