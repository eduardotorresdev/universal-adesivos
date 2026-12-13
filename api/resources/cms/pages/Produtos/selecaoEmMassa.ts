/**
 * Seleção da listagem de produtos para ativar/desativar em massa (#97). Ou ids explícitos
 * (linha a linha / página), ou "todos do filtro atual" (a API reaplica os filtros).
 */
export type Selecao = { ids: number[]; todosDoFiltro: boolean };

export const vazia: Selecao = { ids: [], todosDoFiltro: false };

export const marcado = (s: Selecao, id: number) => s.todosDoFiltro || s.ids.includes(id);

export const quantos = (s: Selecao, totalDoFiltro: number) => (s.todosDoFiltro ? totalDoFiltro : s.ids.length);

/** Desmarcar uma linha em "todos do filtro" volta para a seleção explícita (a página, menos ela). */
export function alternar(s: Selecao, id: number, idsDaPagina: number[]): Selecao {
    if (s.todosDoFiltro) return { ids: idsDaPagina.filter((i) => i !== id), todosDoFiltro: false };
    return { ids: s.ids.includes(id) ? s.ids.filter((i) => i !== id) : [...s.ids, id], todosDoFiltro: false };
}

export const paginaInteira = (s: Selecao, idsDaPagina: number[]) =>
    idsDaPagina.length > 0 && idsDaPagina.every((id) => marcado(s, id));

/** Checkbox do cabeçalho: marca a página toda, ou desmarca se ela já estava toda marcada. */
export function alternarPagina(s: Selecao, idsDaPagina: number[]): Selecao {
    if (paginaInteira(s, idsDaPagina)) {
        return { ids: (s.todosDoFiltro ? [] : s.ids).filter((id) => !idsDaPagina.includes(id)), todosDoFiltro: false };
    }
    return { ids: [...new Set([...s.ids, ...idsDaPagina])], todosDoFiltro: false };
}

const PARAMS_DA_PAGINA = ["offset", "limit", "orderColumn", "orderDir"];

/** Filtros da listagem (busca + filtros nomeados), sem paginação/ordem: trocá-los zera a seleção. */
export function filtrosDaListagem(params: Record<string, unknown>): Record<string, unknown> {
    return Object.fromEntries(
        Object.entries(params).filter(([k, v]) => !PARAMS_DA_PAGINA.includes(k) && v !== "" && v != null)
    );
}

/** Corpo de POST produtos/ativacoes|desativacoes. */
export const corpo = (s: Selecao, filtros: Record<string, unknown>) =>
    s.todosDoFiltro ? { ...filtros, todos: true } : { ids: s.ids };
