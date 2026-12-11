import AsyncStorage from '@react-native-async-storage/async-storage';
import { Platform } from 'react-native';

const RECENTS_KEY = 'ua:search:recents';

export async function readRecents(): Promise<string[]> {
  try {
    const raw =
      Platform.OS === 'web' && typeof window !== 'undefined'
        ? window.localStorage.getItem(RECENTS_KEY)
        : await AsyncStorage.getItem(RECENTS_KEY);
    if (!raw) return [];
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter((x): x is string => typeof x === 'string') : [];
  } catch {
    return [];
  }
}

export async function writeRecents(list: string[]): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.setItem(RECENTS_KEY, JSON.stringify(list));
    return;
  }
  await AsyncStorage.setItem(RECENTS_KEY, JSON.stringify(list));
}

export async function clearRecentsValue(): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.removeItem(RECENTS_KEY);
    return;
  }
  await AsyncStorage.removeItem(RECENTS_KEY);
}
