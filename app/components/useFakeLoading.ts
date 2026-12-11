/** Simula um carregamento para exibir os skeletons no playground. */
import { useEffect, useState } from 'react';

export function useFakeLoading(ms = 1100): boolean {
  const [loading, setLoading] = useState(true);
  useEffect(() => {
    const t = setTimeout(() => setLoading(false), ms);
    return () => clearTimeout(t);
  }, [ms]);
  return loading;
}
