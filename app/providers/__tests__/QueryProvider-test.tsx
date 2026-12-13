/**
 * `QueryProvider` (#11): client com os defaults do app e foco ligado ao AppState no nativo
 * (sem isso o catálogo ficava velho até matar o app).
 */
import React from 'react';
import { AppState, AppStateStatus, Platform } from 'react-native';
import { focusManager, useQueryClient } from '@tanstack/react-query';
import { renderHook } from '@testing-library/react-native';

import { QueryProvider } from '@/providers/QueryProvider';
import { shouldRetryQuery } from '@/lib/queryRetry';

const wrapper = ({ children }: { children: React.ReactNode }) => <QueryProvider>{children}</QueryProvider>;

describe('QueryProvider', () => {
  // Outras libs também escutam o AppState: guardamos todos e checamos o efeito no focusManager.
  let listeners: ((s: AppStateStatus) => void)[] = [];
  const emitir = (s: AppStateStatus) => listeners.forEach((cb) => cb(s));
  const remove = jest.fn();
  const originalOS = Platform.OS;

  beforeEach(() => {
    listeners = [];
    remove.mockClear();
    jest.spyOn(AppState, 'addEventListener').mockImplementation((_type, cb) => {
      listeners.push(cb as (s: AppStateStatus) => void);
      return { remove } as ReturnType<typeof AppState.addEventListener>;
    });
    jest.spyOn(focusManager, 'setFocused');
  });

  afterEach(() => {
    jest.restoreAllMocks();
    Platform.OS = originalOS;
  });

  it('expõe um QueryClient com o retry do app e staleTime de 30s', () => {
    const { result } = renderHook(() => useQueryClient(), { wrapper });

    const queries = result.current.getDefaultOptions().queries;
    expect(queries?.retry).toBe(shouldRetryQuery);
    expect(queries?.staleTime).toBe(30_000);
  });

  it('mantém o mesmo client entre re-renders (o cache não se perde)', () => {
    const { result, rerender } = renderHook(() => useQueryClient(), { wrapper });
    const primeiro = result.current;

    rerender({});

    expect(result.current).toBe(primeiro);
  });

  it('no nativo, liga o foco do React Query ao AppState e remove o listener ao desmontar', () => {
    Platform.OS = 'ios';
    const { unmount } = renderHook(() => useQueryClient(), { wrapper });

    emitir('background');
    expect(focusManager.setFocused).toHaveBeenLastCalledWith(false);

    emitir('active');
    expect(focusManager.setFocused).toHaveBeenLastCalledWith(true);

    const removidosAntes = remove.mock.calls.length;
    unmount();
    expect(remove.mock.calls.length).toBeGreaterThan(removidosAntes);
  });

  it('na web não liga o foco ao AppState (o React Query já usa o foco da janela)', () => {
    Platform.OS = 'web';
    renderHook(() => useQueryClient(), { wrapper });

    emitir('background');
    expect(focusManager.setFocused).not.toHaveBeenCalled();
  });
});
