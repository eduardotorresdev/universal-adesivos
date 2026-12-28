/** Último "recebe ofertas" respondido pelo backend para este aparelho (no web vira localStorage). */
import AsyncStorage from '@react-native-async-storage/async-storage';

const KEY = 'ua:ofertas';

export async function readOfertas(): Promise<boolean> {
  return (await AsyncStorage.getItem(KEY)) === 'true';
}

export async function writeOfertas(ofertas: boolean): Promise<void> {
  await AsyncStorage.setItem(KEY, String(ofertas));
}
