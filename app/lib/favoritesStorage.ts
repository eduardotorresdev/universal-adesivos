/**
 * Buffer local de favoritos do **convidado** (AsyncStorage). Espelha
 * `lib/recentSearchesStorage` (dual-platform web localStorage / native
 * AsyncStorage, try-catch + type guard) — guarda os `produto_id` favoritados
 * antes de existir sessão. Mora em `lib/` por ser storage cross-cutting, fora do
 * módulo, igual aos recents. Ver `docs/adr/0006-favoritos-buffer-convidado-merge-no-login.md`.
 */
import AsyncStorage from '@react-native-async-storage/async-storage';
import { Platform } from 'react-native';

const FAVORITES_KEY = 'ua:favorites:guest';

export async function readFavorites(): Promise<number[]> {
  try {
    const raw =
      Platform.OS === 'web' && typeof window !== 'undefined'
        ? window.localStorage.getItem(FAVORITES_KEY)
        : await AsyncStorage.getItem(FAVORITES_KEY);
    if (!raw) return [];
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter((x): x is number => typeof x === 'number') : [];
  } catch {
    return [];
  }
}

export async function writeFavorites(ids: number[]): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.setItem(FAVORITES_KEY, JSON.stringify(ids));
    return;
  }
  await AsyncStorage.setItem(FAVORITES_KEY, JSON.stringify(ids));
}

export async function clearFavoritesValue(): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.removeItem(FAVORITES_KEY);
    return;
  }
  await AsyncStorage.removeItem(FAVORITES_KEY);
}
