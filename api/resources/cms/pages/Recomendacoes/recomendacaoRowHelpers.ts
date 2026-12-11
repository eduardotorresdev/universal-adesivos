export type Produto = { id: number; title: string };
export type Categoria = { id: number; title: string };

export type RecomendacaoRow = {
    id: number;
    gatilho_tipo: "produto" | "categoria" | "global";
    produto_gatilho: Produto | null;
    categoria_gatilho: Categoria | null;
    produto_recomendado: Produto | null;
    prioridade: number;
    ativo: boolean;
};

export const descreverGatilho = (row: RecomendacaoRow): string => {
    if (row.gatilho_tipo === "produto")
        return `Produto: ${row.produto_gatilho?.title ?? "—"}`;
    if (row.gatilho_tipo === "categoria")
        return `Categoria: ${row.categoria_gatilho?.title ?? "—"}`;
    return "Global";
};

// PUT reenvia o objeto completo: RecomendacaoRequest exige os campos de gatilho a cada update.
const montarPayloadBase = (row: RecomendacaoRow) => ({
    gatilho_tipo: row.gatilho_tipo,
    gatilho_produto_id: row.produto_gatilho?.id ?? null,
    gatilho_categoria_id: row.categoria_gatilho?.id ?? null,
    produto_recomendado_id: row.produto_recomendado?.id,
    prioridade: row.prioridade,
    ativo: row.ativo,
});

export const montarPayloadToggleAtivo = (row: RecomendacaoRow) => ({
    ...montarPayloadBase(row),
    ativo: !row.ativo,
});

export const montarPayloadPrioridade = (
    row: RecomendacaoRow,
    prioridade: number
) => ({
    ...montarPayloadBase(row),
    prioridade,
});
