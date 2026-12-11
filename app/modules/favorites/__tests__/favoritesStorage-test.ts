/**
 * Buffer local de favoritos (convidado) — persistência crua no AsyncStorage,
 * espelhando o teste de `recentSearchesStorage`.
 */
import AsyncStorage from '@react-native-async-storage/async-storage';

import {
  clearFavoritesValue,
  readFavorites,
  writeFavorites,
} from '@/lib/favoritesStorage';

const KEY = 'ua:favorites:guest';

beforeEach(async () => {
  await AsyncStorage.clear();
});

describe('favoritesStorage', () => {
  it('lê vazio quando não há nada persistido', async () => {
    expect(await readFavorites()).toEqual([]);
  });

  it('write persiste a lista e read a recupera (sobrevive a "reabrir")', async () => {
    await writeFavorites([764, 768]);

    // Lê do storage cru, sem passar pela função, p/ provar o formato persistido.
    const stored = await AsyncStorage.getItem(KEY);
    expect(JSON.parse(stored!)).toEqual([764, 768]);

    // Uma nova "sessão" (read independente) recupera o mesmo buffer.
    expect(await readFavorites()).toEqual([764, 768]);
  });

  it('descarta valores que não são número (payload corrompido)', async () => {
    await AsyncStorage.setItem(KEY, JSON.stringify([764, 'x', null, 768]));
    expect(await readFavorites()).toEqual([764, 768]);
  });

  it('clear zera o buffer', async () => {
    await writeFavorites([764]);
    await clearFavoritesValue();
    expect(await AsyncStorage.getItem(KEY)).toBeNull();
    expect(await readFavorites()).toEqual([]);
  });
});
