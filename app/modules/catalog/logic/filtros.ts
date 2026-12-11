/**
 * Helpers puros da logic de filtros — a cascata `depends_on` e o draft.
 * Sem React: testáveis em isolamento.
 */
import type { FiltroCatalogo } from '@/types/catalog';

export type FiltrosDraft = Record<string, string[]>;

/** Mapa slug do filtro → slug do pai (depends_on), null no topo. */
export function dependsOnMap(defs: FiltroCatalogo[]): Record<string, string | null> {
  return Object.fromEntries(defs.map((f) => [f.slug, f.depends_on ?? null]));
}

/**
 * Remove (em cascata) seleções cujo filtro-pai não tem seleção. Ex.: limpar a
 * marca limpa modelo → cilindrada → ano. Também descarta entradas vazias.
 */
export function pruneCascade(
  draft: FiltrosDraft,
  depMap: Record<string, string | null>,
): FiltrosDraft {
  const result: FiltrosDraft = {};
  for (const [slug, opcoes] of Object.entries(draft)) {
    if (opcoes.length) result[slug] = opcoes;
  }

  let changed = true;
  while (changed) {
    changed = false;
    for (const slug of Object.keys(result)) {
      const parent = depMap[slug];
      if (parent && !(result[parent]?.length ?? 0)) {
        delete result[slug];
        changed = true;
      }
    }
  }
  return result;
}

/** Seções visíveis: pai null OU pai com seleção no draft. Mantém a ordem da API. */
export function visibleSections(defs: FiltroCatalogo[], draft: FiltrosDraft): FiltroCatalogo[] {
  return defs.filter((f) => {
    const parent = f.depends_on ?? null;
    return !parent || (draft[parent]?.length ?? 0) > 0;
  });
}

/** Liga/desliga uma opção dentro do seu filtro (OR dentro do filtro). */
export function toggleOpcao(
  draft: FiltrosDraft,
  filtroSlug: string,
  opcaoSlug: string,
): FiltrosDraft {
  const current = draft[filtroSlug] ?? [];
  const next = current.includes(opcaoSlug)
    ? current.filter((s) => s !== opcaoSlug)
    : [...current, opcaoSlug];

  const result = { ...draft, [filtroSlug]: next };
  if (!next.length) delete result[filtroSlug];
  return result;
}

export function countSelected(draft: FiltrosDraft): number {
  return Object.values(draft).reduce((acc, opcoes) => acc + opcoes.length, 0);
}
