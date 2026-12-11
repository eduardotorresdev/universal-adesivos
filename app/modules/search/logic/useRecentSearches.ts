import { useCallback, useEffect, useState } from 'react';

import { clearRecentsValue, readRecents, writeRecents } from '@/lib/recentSearchesStorage';

const MAX_RECENTS = 5;

export type RecentSearches = {
  recents: string[];
  add: (term: string) => void;
  remove: (term: string) => void;
  clear: () => void;
};

export function pushRecent(list: string[], term: string): string[] {
  const trimmed = term.trim();
  if (!trimmed) return list;
  const without = list.filter((t) => t.toLowerCase() !== trimmed.toLowerCase());
  return [trimmed, ...without].slice(0, MAX_RECENTS);
}

export function useRecentSearches(): RecentSearches {
  const [recents, setRecents] = useState<string[]>([]);

  useEffect(() => {
    readRecents().then(setRecents);
  }, []);

  const add = useCallback((term: string) => {
    setRecents((prev) => {
      const next = pushRecent(prev, term);
      writeRecents(next).catch(() => {});
      return next;
    });
  }, []);

  const remove = useCallback((term: string) => {
    setRecents((prev) => {
      const next = prev.filter((t) => t.toLowerCase() !== term.toLowerCase());
      writeRecents(next).catch(() => {});
      return next;
    });
  }, []);

  const clear = useCallback(() => {
    setRecents([]);
    clearRecentsValue().catch(() => {});
  }, []);

  return { recents, add, remove, clear };
}
