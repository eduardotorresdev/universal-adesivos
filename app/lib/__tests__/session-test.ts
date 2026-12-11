import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';

import { clearSession, getSession, onSessionCleared, setAccessToken, setSession } from '@/lib/session';
import { ClienteSession } from '@/types/auth';

const PROFILE_KEY = 'ua:cliente:profile';
const ACCESS_TOKEN_KEY = 'ua_cliente_access_token';
const REFRESH_TOKEN_KEY = 'ua_cliente_refresh_token';

const sessionFixture: ClienteSession = {
  user: {
    id: 1,
    nome: 'Cliente Teste',
    nome_curto: 'Cliente',
    email: 'cliente@example.test',
    dados: { tipo_pessoa: 1, cpf_cnpj: '123.456.789-00' },
    endereco: { logradouro: 'Rua Teste', bairro: 'Centro', cidade_id: 1 },
  },
  token: 'access-token-1',
  refreshToken: 'refresh-token-1',
};

declare const globalThis: { clearSecureStoreMock?: () => void };

beforeEach(async () => {
  await AsyncStorage.clear();
  globalThis.clearSecureStoreMock?.();
  // Zera o sessionCache module-level (senão vaza entre testes).
  await clearSession();
  await AsyncStorage.clear();
  globalThis.clearSecureStoreMock?.();
});

describe('session storage split', () => {
  it('setSession grava tokens no SecureStore e perfil no AsyncStorage (separados)', async () => {
    await setSession(sessionFixture);

    // Tokens cifrados no SecureStore.
    await expect(SecureStore.getItemAsync(ACCESS_TOKEN_KEY)).resolves.toBe('access-token-1');
    await expect(SecureStore.getItemAsync(REFRESH_TOKEN_KEY)).resolves.toBe('refresh-token-1');

    // Perfil (não-sensível) no AsyncStorage, SEM tokens no blob.
    const rawProfile = await AsyncStorage.getItem(PROFILE_KEY);
    const parsed = JSON.parse(rawProfile!);
    expect(parsed).toEqual(sessionFixture.user);
    expect(parsed).not.toHaveProperty('token');
    expect(parsed).not.toHaveProperty('refreshToken');
  });

  it('getSession recompõe a sessão de perfil + tokens', async () => {
    await setSession(sessionFixture);
    await expect(getSession()).resolves.toEqual(sessionFixture);
  });

  it('clearSession remove tokens e perfil dos dois storages', async () => {
    await setSession(sessionFixture);
    await clearSession();

    await expect(SecureStore.getItemAsync(ACCESS_TOKEN_KEY)).resolves.toBeNull();
    await expect(SecureStore.getItemAsync(REFRESH_TOKEN_KEY)).resolves.toBeNull();
    await expect(AsyncStorage.getItem(PROFILE_KEY)).resolves.toBeNull();
    await expect(getSession()).resolves.toBeNull();
  });

  it('clearSession avisa os listeners (até o cancelamento da inscrição)', async () => {
    const listener = jest.fn();
    const off = onSessionCleared(listener);
    await clearSession();
    off();
    await clearSession();
    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('setAccessToken troca só o access token, preservando refresh e perfil', async () => {
    await setSession(sessionFixture);
    await setAccessToken('access-token-2');

    await expect(SecureStore.getItemAsync(ACCESS_TOKEN_KEY)).resolves.toBe('access-token-2');
    await expect(SecureStore.getItemAsync(REFRESH_TOKEN_KEY)).resolves.toBe('refresh-token-1');

    const parsed = JSON.parse((await AsyncStorage.getItem(PROFILE_KEY))!);
    expect(parsed).toEqual(sessionFixture.user);

    const session = await getSession();
    expect(session?.token).toBe('access-token-2');
  });

  it('getSession retorna null se faltar tokens (perfil sem tokens não é sessão)', async () => {
    // Isola o módulo para simular boot frio lendo direto do storage.
    await jest.isolateModulesAsync(async () => {
      const storage = require('@/lib/sessionStorage');
      const session = require('@/lib/session');
      await storage.writeProfile(sessionFixture.user);
      // sem writeTokens → sessão inválida
      await expect(session.getSession()).resolves.toBeNull();
    });
  });

  it('hidrata a sessão de storage no boot frio (cache vazio)', async () => {
    await jest.isolateModulesAsync(async () => {
      const storage = require('@/lib/sessionStorage');
      const session = require('@/lib/session');
      await storage.writeProfile(sessionFixture.user);
      await storage.writeTokens({
        token: sessionFixture.token,
        refreshToken: sessionFixture.refreshToken,
      });
      await expect(session.getSession()).resolves.toEqual(sessionFixture);
    });
  });
});
