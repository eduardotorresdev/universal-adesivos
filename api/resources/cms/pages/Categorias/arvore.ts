// Módulo Categorias: a árvore inteira (tipos, marcas › modelos e detalhes) num CRUD só, sobre `categorias/nos`
// (contrato em docs/arvore-api-contrato.md). Lógica pura + chamadas; a tela é Categorias.tsx.

import api from "@cms/api";

export type NoAdmin = {
    id: number;
    parent_id: number | null;
    grupo: string;
    title: string;
    status_id: number;
    ordem: number;
    metadata?: { hex?: string; ano_inicio?: number; ano_fim?: number } | null;
    segmento_ids?: number[];
    foto?: { id: number; url: string } | null;
    visibilidade?: { produtos: number; exclusivos: number; motivo: string | null };
};

export type Segmento = { id: number; nome: string };

export type Grupo = {
    grupo: string;
    titulo: string;
    /** Nome de um item da raiz e de um filho ("marca" / "modelo"). */
    item: string;
    filho?: string;
    /** Profundidade máxima da API: tipo e moto têm 2 níveis, os detalhes 1. */
    niveis: number;
};

export const GRUPOS: Grupo[] = [
    { grupo: "tipo", titulo: "Tipos de produto", item: "tipo", filho: "subtipo", niveis: 2 },
    { grupo: "moto", titulo: "Marcas e modelos", item: "marca", filho: "modelo", niveis: 2 },
    { grupo: "cilindrada", titulo: "Cilindradas", item: "cilindrada", niveis: 1 },
    { grupo: "ano", titulo: "Anos", item: "ano", niveis: 1 },
    { grupo: "acabamento", titulo: "Acabamentos", item: "acabamento", niveis: 1 },
    { grupo: "tema", titulo: "Temas", item: "tema", niveis: 1 },
    { grupo: "cor", titulo: "Cores", item: "cor", niveis: 1 },
];

export const grupoDe = (grupo: string) => GRUPOS.find((g) => g.grupo === grupo)!;

type Ordenavel = { title: string; ordem?: number };
const porOrdem = (a: Ordenavel, b: Ordenavel) =>
    (a.ordem ?? 0) - (b.ordem ?? 0) || a.title.localeCompare(b.title, "pt-BR");

export const filhosDe = <T extends Ordenavel & { grupo: string; parent_id: number | null }>(
    nos: T[],
    grupo: string,
    paiId: number | null
): T[] => nos.filter((n) => n.grupo === grupo && n.parent_id === paiId).sort(porOrdem);

/** O nó e seus ancestrais, da raiz até ele. */
export function caminho<T extends { id: number; parent_id: number | null }>(no: T, nos: T[]): T[] {
    const lista = [no];
    for (let pai = nos.find((n) => n.id === no.parent_id); pai; pai = nos.find((n) => n.id === pai!.parent_id))
        lista.unshift(pai);
    return lista;
}

export const podeTerFilho = (no: NoAdmin, nos: NoAdmin[]) =>
    caminho(no, nos).length < grupoDe(no.grupo).niveis;

/**
 * Para onde o nó pode ir (PUT categorias/nos/{id} com `parent_id`): `null` = 1º nível.
 * Tipo sem filhos vai para outro tipo de 1º nível (ou para o 1º nível); modelo vai para outra marca.
 * Marca, tipo com filhos e grupos planos não se movem: devolve [].
 */
export function destinosDeMover(no: NoAdmin, nos: NoAdmin[]): { id: number | null; rotulo: string }[] {
    const temFilhos = nos.some((n) => n.parent_id === no.id);
    const outros = (grupo: string) =>
        filhosDe(nos, grupo, null).filter((n) => n.id !== no.id && n.id !== no.parent_id);
    if (no.grupo === "tipo" && !temFilhos)
        return [
            ...(no.parent_id ? [{ id: null, rotulo: "1º nível (tipo principal)" }] : []),
            ...outros("tipo").map((n) => ({ id: n.id, rotulo: n.title })),
        ];
    if (no.grupo === "moto" && no.parent_id) return outros("moto").map((n) => ({ id: n.id, rotulo: n.title }));
    return [];
}

/** Ids que ficam na tela com a busca: quem casa e os ancestrais (para mostrar onde está). */
export function idsDaBusca(nos: NoAdmin[], busca: string): Set<number> | null {
    const termo = semAcento(busca.trim());
    if (!termo) return null;
    const ids = new Set<number>();
    nos.filter((n) => semAcento(n.title).includes(termo)).forEach((n) => caminho(n, nos).forEach((c) => ids.add(c.id)));
    return ids;
}

const semAcento = (s: string) => s.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();

/** "2019", "2019 a 2022", "até 2017", "2018 em diante" -> extremos do ano (null se não entendeu). */
export function anoDoTexto(texto: string): { ano_inicio?: number; ano_fim?: number } | null {
    const anos = (texto.match(/\d{4}/g) ?? []).map(Number);
    if (!anos.length || anos.length > 2) return null;
    if (anos.length === 2) return { ano_inicio: Math.min(...anos), ano_fim: Math.max(...anos) };
    if (/at[eé]/i.test(texto)) return { ano_fim: anos[0] };
    if (/diante|acima|\+/i.test(texto)) return { ano_inicio: anos[0] };
    return { ano_inicio: anos[0], ano_fim: anos[0] };
}

/**
 * Sobe/desce `id` entre os irmãos. Renumera todos (0..n-1) e devolve só os que mudaram de `ordem`;
 * assim funciona mesmo quando vários têm a mesma ordem (comum nos nós espelhados).
 */
export function reordenar(irmaos: NoAdmin[], id: number, direcao: -1 | 1) {
    const lista = [...irmaos].sort(porOrdem);
    const i = lista.findIndex((n) => n.id === id);
    const j = i + direcao;
    if (i < 0 || j < 0 || j >= lista.length) return [];
    [lista[i], lista[j]] = [lista[j], lista[i]];
    return lista
        .map((no, ordem) => ({ no, ordem }))
        .filter(({ no, ordem }) => no.ordem !== ordem)
        .map(({ no, ordem }) => ({ id: no.id, ordem }));
}

type Mudanca = Partial<{
    title: string;
    status_id: number;
    ordem: number;
    hex: string;
    ano_inicio: number | null;
    ano_fim: number | null;
    foto_id: number | null;
}>;

/** Corpo do PUT: título/situação/ordem + extremos do ano e a cor, que o PUT reescreve (omitir limpa). */
export function corpoDoPut(no: NoAdmin, mudanca: Mudanca = {}) {
    const corpo: Record<string, unknown> = {
        title: no.title,
        status_id: no.status_id,
        ordem: no.ordem,
        ...mudanca,
    };
    if (no.grupo === "cor") corpo.hex = mudanca.hex ?? no.metadata?.hex;
    if (no.grupo === "ano") {
        corpo.ano_inicio = mudanca.ano_inicio !== undefined ? mudanca.ano_inicio : no.metadata?.ano_inicio;
        corpo.ano_fim = mudanca.ano_fim !== undefined ? mudanca.ano_fim : no.metadata?.ano_fim;
    }
    return Object.fromEntries(
        Object.entries(corpo).filter(([, v]) => v !== undefined && v !== null && v !== "")
    );
}

/** Corpo do POST. `pai`: subtipo (tipo) ou modelo (moto). */
export function corpoDoPost(
    grupo: string,
    form: { title: string; hex?: string; ano_inicio?: string | number; ano_fim?: string | number },
    pai?: Pick<NoAdmin, "id"> | null
) {
    const corpo: Record<string, unknown> = { grupo, title: form.title.trim(), status_id: 1 };
    if (grupo === "moto") corpo.papel = pai ? "modelo" : "marca";
    if (pai) corpo.parent_id = pai.id;
    if (grupo === "cor" && form.hex) corpo.hex = form.hex;
    if (grupo === "ano") {
        if (form.ano_inicio) corpo.ano_inicio = Number(form.ano_inicio);
        if (form.ano_fim) corpo.ano_fim = Number(form.ano_fim);
    }
    return corpo;
}

/** Aviso antes de vincular um segmento ao nó: quantos produtos viram exclusivos (ADR 0015). */
export function avisoDeVinculo(no: NoAdmin, segmento: Segmento): string {
    const n = no.visibilidade?.produtos ?? 0;
    if (n === 0)
        return `"${no.title}" ainda não tem produtos. Os que forem cadastrados nele já nascem exclusivos de ${segmento.nome}.`;
    const hoje = no.visibilidade?.motivo ? ` Hoje: ${no.visibilidade.motivo}.` : "";
    return n === 1
        ? `1 produto de "${no.title}" passa a ser exclusivo de ${segmento.nome} e some para quem não é desse grupo.${hoje}`
        : `${n} produtos de "${no.title}" passam a ser exclusivos de ${segmento.nome} e somem para quem não é desse grupo.${hoje}`;
}

/** Mensagem de erro da API (422 do contrato) para mostrar ao usuário. */
export const mensagemDeErro = (e: any, padrao: string): string => {
    const campos = Object.values((e?.response?.data?.errors ?? {}) as Record<string, string[]>);
    return campos[0]?.[0] || e?.response?.data?.message || padrao;
};

export const lerNosAdmin = async (): Promise<NoAdmin[]> =>
    (await api.get("categorias/nos")).data?.data ?? [];
export const criarNo = (corpo: Record<string, unknown>) => api.post("categorias/nos", corpo);
export const atualizarNo = (id: number, corpo: Record<string, unknown>) =>
    api.put(`categorias/nos/${id}`, corpo);
export const apagarNo = (id: number) => api.delete(`categorias/nos/${id}`);
export const vincularSegmento = (segmentoId: number, noId: number) =>
    api.post(`segmentos/${segmentoId}/categorias`, { categoria_id: noId });
export const desvincularSegmento = (segmentoId: number, noId: number) =>
    api.delete(`segmentos/${segmentoId}/categorias/${noId}`);
/** Produtos do nó na visão do admin (inclui inativos e escondidos). */
export const lerProdutosDoNo = async (id: number, limite = 50) =>
    (
        await api.get("produtos/table", {
            params: { offset: 0, limit: limite, orderColumn: "title", orderDir: "asc", categoria_no: id },
        })
    ).data as { records: any[]; total_items: number };
