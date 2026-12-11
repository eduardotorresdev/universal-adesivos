// "Onde aparece": hoje o produto mora numa categoria (`categoria_id`), em até 2 níveis (ADR 0021).
// Na fase 3 da ADR 0022 este seletor vira Tipo › Marca › Modelo; a tela só conhece `opcoesDeCategoria`.

import api from "@cms/api";

export type Categoria = {
    id: number;
    title: string;
    parent_id?: number | null;
    status_id?: number;
};

export type CategoriaOpcao = { id: number; rotulo: string };

/** Opções com o caminho inteiro ("Protetores › Biz 125"), em ordem alfabética; a inativa avisa que está escondida. */
export function opcoesDeCategoria(categorias: Categoria[]): CategoriaOpcao[] {
    const porId = new Map(categorias.map((c) => [c.id, c]));
    return categorias
        .map((c) => {
            const pai = c.parent_id ? porId.get(c.parent_id) : undefined;
            const escondida = c.status_id === 2 || pai?.status_id === 2;
            return {
                id: c.id,
                caminho: pai ? `${pai.title} › ${c.title}` : c.title,
                escondida,
            };
        })
        // Pelo caminho sem o aviso, para a mãe vir antes das filhas.
        .sort((a, b) => a.caminho.localeCompare(b.caminho, "pt-BR"))
        .map(({ id, caminho, escondida }) => ({
            id,
            rotulo: caminho + (escondida ? " (escondida da loja)" : ""),
        }));
}

// ---------- Árvore Tipo › Marca › Modelo (ADR 0022, fase 3; contrato em docs/arvore-api-contrato.md) ----------
// O tipo principal continua em `categoria_id`. Os nós extras (outros tipos, marca, modelo e detalhes)
// vão por GET|PUT produtos/{id}/categorias. O PUT substitui o conjunto: sempre parte do que foi lido.

export type No = {
    id: number;
    parent_id: number | null;
    grupo: string;
    title: string;
    status_id: number;
    visibilidade?: { motivo: string | null };
};

/** Detalhes planos (filtros), fora do caminho Tipo › Marca › Modelo. */
export const DETALHES: [string, string][] = [
    ["cilindrada", "Cilindrada"],
    ["ano", "Ano"],
    ["acabamento", "Acabamento"],
    ["tema", "Tema"],
];

/** Todos os nós do admin, ou null quando a API ainda não tem a árvore: a tela fica só com a categoria. */
export async function lerNos(): Promise<No[] | null> {
    try {
        const resposta = await api.get("categorias/nos");
        const nos = resposta.data?.data ?? resposta.data;
        return Array.isArray(nos) ? nos : null;
    } catch (e) {
        return null;
    }
}

/** Nós extras já gravados no produto (com ancestrais e as cores, que esta tela só preserva). */
export async function lerExtras(produtoId: number | string): Promise<number[]> {
    const resposta = await api.get(`produtos/${produtoId}/categorias`);
    return resposta.data?.categoria_ids ?? [];
}

/** Grava o conjunto completo de nós extras (substituição). */
export const gravarExtras = (produtoId: number | string, ids: number[]) =>
    api.put(`produtos/${produtoId}/categorias`, { categoria_ids: ids });

/** O que dá para escolher: só nós ativos, marcas com seus modelos e os detalhes por grupo. */
export function montarEscolhas(nos: No[]) {
    const ativos = nos.filter((no) => no.status_id === 1);
    const doGrupo = (grupo: string) => ativos.filter((no) => no.grupo === grupo);
    const motos = doGrupo("moto");
    return {
        tipos: doGrupo("tipo"),
        marcas: motos
            .filter((no) => no.parent_id === null)
            .map((marca) => ({
                marca,
                modelos: motos.filter((no) => no.parent_id === marca.id),
            })),
        detalhes: DETALHES.map(([grupo, titulo]) => ({
            grupo,
            titulo,
            nos: doGrupo(grupo),
        })).filter((detalhe) => detalhe.nos.length > 0),
    };
}

/**
 * Marca ou desmarca um nó nos extras. Marcar o modelo leva a marca junto (a API faz o mesmo);
 * desmarcar a marca tira os modelos dela. Os outros ids (cores, nós inativos) ficam como estão.
 */
export function alternarNo(extras: number[], no: No, nos: No[]): number[] {
    if (extras.includes(no.id)) {
        const filhos = nos.filter((n) => n.parent_id === no.id).map((n) => n.id);
        return extras.filter((id) => id !== no.id && !filhos.includes(id));
    }
    const novos = [no.id, ...(no.parent_id ? [no.parent_id] : [])];
    return [...extras, ...novos.filter((id) => !extras.includes(id))];
}

/** "Honda › Biz, Pop": onde o cliente acha o produto, depois do tipo (regra 4 do contrato). */
export function resumoDasMotos(extras: number[], nos: No[]): string {
    const marcados = nos.filter((no) => no.grupo === "moto" && extras.includes(no.id));
    const modelos = marcados.filter((no) => no.parent_id !== null);
    return marcados
        .filter((no) => no.parent_id === null)
        .map((marca) => {
            const dela = modelos.filter((m) => m.parent_id === marca.id);
            if (dela.length)
                return `${marca.title} › ${dela.map((m) => m.title).join(", ")}`;
            // Com algum modelo marcado, a marca sozinha não entra no caminho.
            return modelos.length ? null : marca.title;
        })
        .filter(Boolean)
        .join(" · ");
}
