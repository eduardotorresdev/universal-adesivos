/**
 * Identidade fraca do aparelho para telemetria de Recomendação (ADR 0012):
 * UUID persistido, gerado uma vez e reusado guest **e** logado (sobrevive ao
 * login — não há fusão de janela, ver plano #94). Espelha `lib/cartStorage`
 * (AsyncStorage no nativo, `localStorage` no web).
 */
import * as Crypto from 'expo-crypto';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { Platform } from 'react-native';

const DEVICE_ID_KEY = 'ua:device_id';

async function readDeviceId(): Promise<string | null> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    return window.localStorage.getItem(DEVICE_ID_KEY);
  }
  return AsyncStorage.getItem(DEVICE_ID_KEY);
}

async function writeDeviceId(id: string): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.setItem(DEVICE_ID_KEY, id);
    return;
  }
  await AsyncStorage.setItem(DEVICE_ID_KEY, id);
}

/** Lê o device id persistido ou gera e persiste um novo na primeira chamada. */
export async function getDeviceId(): Promise<string> {
  const existing = await readDeviceId();
  if (existing) return existing;

  const id = Crypto.randomUUID();
  await writeDeviceId(id);
  return id;
}
