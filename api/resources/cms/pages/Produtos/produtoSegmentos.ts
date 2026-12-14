export type SegmentoOpcao = {
    id: number;
    nome: string;
    ativo: boolean;
};

// Alterna a marcação de um Segmento no set selecionado do multi-select do
// form de Produto (ADR 0015): ligar ≥1 segmento é o que torna o produto
// exclusivo; lista vazia = produto aberto.
export const alternarSegmentoId = (
    selecionados: number[],
    id: number
): number[] =>
    selecionados.includes(id)
        ? selecionados.filter((atual) => atual !== id)
        : [...selecionados, id];

// Lê os segmentos já vinculados ao produto a partir do payload de
// `GET produtos/{id}` (o backend eager-carrega `Segmentos` no beforeShow).
// A tolerância defensiva permanece: se a relação vier ausente ou malformada,
// cai para nenhum selecionado em vez de quebrar a tela.
export const extrairSegmentoIdsAtuais = (produto: unknown): number[] => {
    if (!produto || typeof produto !== "object") return [];

    const segmentos = (produto as { segmentos?: unknown }).segmentos;
    if (!Array.isArray(segmentos)) return [];

    return segmentos
        .map((segmento) =>
            segmento && typeof segmento === "object" && "id" in segmento
                ? Number((segmento as { id: unknown }).id)
                : null
        )
        .filter((id): id is number => id !== null && !Number.isNaN(id));
};

// Segmentos herdados de uma categoria exclusiva (`origem: "categoria"`, #115): id → nome da
// categoria. O form os mostra marcados e desabilitados; só saem pela categoria.
export const extrairSegmentosHerdados = (
    produto: unknown
): Record<number, string> => {
    const segmentos = (produto as { segmentos?: unknown } | null)?.segmentos;
    if (!Array.isArray(segmentos)) return {};

    return Object.fromEntries(
        segmentos
            .filter((s) => s?.origem === "categoria")
            .map((s) => [Number(s.id), String(s.via_categoria ?? "")])
    );
};
