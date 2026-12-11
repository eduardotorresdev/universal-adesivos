import AsyncStorage from '@react-native-async-storage/async-storage';
import { act, renderHook, waitFor } from '@testing-library/react-native';

import { pushRecent } from '@/modules/search/logic/useRecentSearches';
import { useRecentSearches } from '@/modules/search';

beforeEach(async () => {
  await AsyncStorage.clear();
});

describe('pushRecent (pure)', () => {
  it('adiciona o termo no topo', () => {
    expect(pushRecent([], 'adesivo')).toEqual(['adesivo']);
  });

  it('dedupe case-insensitive, preserva o casing mais recente', () => {
    expect(pushRecent(['adesivo'], 'ADESIVO')).toEqual(['ADESIVO']);
  });

  it('limita a 5 itens, descartando o mais antigo', () => {
    const list = ['e', 'd', 'c', 'b', 'a'];
    expect(pushRecent(list, 'f')).toEqual(['f', 'e', 'd', 'c', 'b']);
  });

  it('ignora termo vazio ou só espaços', () => {
    expect(pushRecent(['a'], '')).toEqual(['a']);
    expect(pushRecent(['a'], '   ')).toEqual(['a']);
  });

  it('move duplicata existente pro topo sem duplicar', () => {
    expect(pushRecent(['c', 'b', 'a'], 'a')).toEqual(['a', 'c', 'b']);
  });
});

describe('useRecentSearches', () => {
  it('monta vazio quando não há nada persistido', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));
  });

  it('add coloca o termo no topo e persiste', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => result.current.add('adesivo'));

    expect(result.current.recents).toEqual(['adesivo']);

    const stored = await AsyncStorage.getItem('ua:search:recents');
    expect(JSON.parse(stored!)).toEqual(['adesivo']);
  });

  it('dedupe case-insensitive no add', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => result.current.add('adesivo'));
    act(() => result.current.add('ADESIVO'));

    expect(result.current.recents).toEqual(['ADESIVO']);
  });

  it('cap em 5 termos', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => {
      for (const t of ['a', 'b', 'c', 'd', 'e', 'f']) {
        result.current.add(t);
      }
    });

    expect(result.current.recents).toHaveLength(5);
    expect(result.current.recents[0]).toBe('f');
    expect(result.current.recents).not.toContain('a');
  });

  it('remove tira um item (case-insensitive) e persiste', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => {
      result.current.add('adesivo');
      result.current.add('manete');
    });

    act(() => result.current.remove('ADESIVO'));

    expect(result.current.recents).toEqual(['manete']);
    const stored = await AsyncStorage.getItem('ua:search:recents');
    expect(JSON.parse(stored!)).toEqual(['manete']);
  });

  it('clear esvazia e persiste', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => result.current.add('adesivo'));
    act(() => result.current.clear());

    expect(result.current.recents).toEqual([]);
    const stored = await AsyncStorage.getItem('ua:search:recents');
    expect(stored).toBeNull();
  });

  it('sobrevive a fechar/reabrir (re-mount carrega do AsyncStorage)', async () => {
    const { result, unmount } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => {
      result.current.add('adesivo');
      result.current.add('manete');
    });

    unmount();

    const { result: result2 } = renderHook(() => useRecentSearches());

    await waitFor(() => {
      expect(result2.current.recents).toEqual(['manete', 'adesivo']);
    });
  });

  it('re-add de termo existente move pro topo sem duplicar', async () => {
    const { result } = renderHook(() => useRecentSearches());
    await waitFor(() => expect(result.current.recents).toEqual([]));

    act(() => {
      result.current.add('a');
      result.current.add('b');
      result.current.add('c');
    });

    act(() => result.current.add('a'));

    expect(result.current.recents).toEqual(['a', 'c', 'b']);
  });
});
