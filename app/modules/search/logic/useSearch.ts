/**
 * Logic da busca — regra de negócio da tela de busca, isolada do presenter.
 *
 * Dona do termo: `query` é o texto cru do input; `term` é o termo comprometido
 * (debounce de 350ms + mínimo de 3 chars) que vira `search` na API. Chama a query
 * paginada, achata as páginas e mapeia `Produto → Product` (forma da view), e
 * deriva `mode`/`count` prontos para o presenter. Estado que afeta dados mora
 * aqui, não no presenter.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { mapProdutoToProduct } from '@/lib/produtoMapper';
import type { Product } from '@/mocks';
import { useSearchProdutosQuery } from '@/modules/search/queries/produtos';
import type { ProdutosParams } from '@/types/catalog';

/** Mínimo de chars para disparar a busca; abaixo disso a tela fica em repouso. */
const MIN_CHARS = 3;
const DEBOUNCE_MS = 350;
const PER_PAGE = 20;

export type SearchMode = 'empty' | 'loading' | 'results';

export type Search = {
  /** Texto cru do input (controlado pelo presenter). */
  query: string;
  /** Atualiza o input; comete o termo após o debounce (≥3 chars). */
  setQuery: (q: string) => void;
  /** Dispara a busca imediatamente (submit do teclado / toque em sugestão). */
  submit: (q: string) => void;
  mode: SearchMode;
  /** Resultados já na forma da view, achatados de todas as páginas. */
  results: Product[];
  /** Total real de produtos (`meta.total`), não `results.length`. */
  count: number;
  /** Carrega a próxima página ao rolar até o fim. */
  loadMore: () => void;
};

function buildSearchParams(term: string): ProdutosParams {
  return { search: term, perPage: PER_PAGE };
}

export function useSearch(): Search {
  const [query, setQueryState] = useState('');
  const [term, setTerm] = useState('');
  const debounce = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => () => clearTimeout(debounce.current), []);

  // Debounce: comete o termo 350ms após a última tecla, se ≥3 chars; abaixo disso
  // zera o termo (volta ao repouso e desabilita a query — não bate na API).
  const setQuery = useCallback((q: string) => {
    setQueryState(q);
    clearTimeout(debounce.current);
    const v = q.trim();
    if (v.length < MIN_CHARS) {
      setTerm('');
      return;
    }
    debounce.current = setTimeout(() => setTerm(v), DEBOUNCE_MS);
  }, []);

  // Submit comete na hora (sem esperar o debounce); ainda exige ≥3 chars.
  const submit = useCallback((q: string) => {
    setQueryState(q);
    clearTimeout(debounce.current);
    const v = q.trim();
    setTerm(v.length >= MIN_CHARS ? v : '');
  }, []);

  const enabled = term.length >= MIN_CHARS;
  const params = useMemo(() => buildSearchParams(term), [term]);
  const infinite = useSearchProdutosQuery(params, enabled);

  const results = useMemo(
    () => infinite.data?.pages.flatMap((page) => page.data.map(mapProdutoToProduct)) ?? [],
    [infinite.data],
  );
  const count = infinite.data?.pages[0]?.meta.total ?? 0;

  const mode: SearchMode = !enabled ? 'empty' : infinite.isPending ? 'loading' : 'results';

  return {
    query,
    setQuery,
    submit,
    mode,
    results,
    count,
    loadMore: () => {
      if (infinite.hasNextPage && !infinite.isFetchingNextPage) infinite.fetchNextPage();
    },
  };
}
