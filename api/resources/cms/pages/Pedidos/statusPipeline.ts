export type PedidoStatusValue =
    | "confirmado"
    | "em_separacao"
    | "separado"
    | "entregue"
    | "cancelado";

export type StatusEvento = {
    de: PedidoStatusValue | null;
    para: PedidoStatusValue;
    created_at: string;
    autor?: { nome: string } | null;
};

export const PIPELINE: PedidoStatusValue[] = [
    "confirmado",
    "em_separacao",
    "separado",
    "entregue",
];

export const REACTIVATE_TARGET: PedidoStatusValue = "confirmado";

export type PipelineView = {
    cancelled: boolean;
    /** Índice do passo atual; entregue = 3; cancelado = -1. */
    active: number;
    delivered: boolean;
    /** Passo → data do primeiro evento que o atingiu. */
    times: Record<number, string>;
};

export function derivePipeline(
    status: PedidoStatusValue,
    eventos: StatusEvento[],
    refYear: number
): PipelineView {
    const cancelled = status === "cancelado";
    const active = PIPELINE.indexOf(status);
    const delivered = status === "entregue";

    // Data de conclusão de cada passo já alcançado: o primeiro evento (em ordem
    // cronológica) que levou o pedido a esse passo ou além. Assim passos pulados
    // herdam a data do evento que os ultrapassou, em vez de ficarem sem data.
    const sorted = [...eventos].sort((a, b) =>
        a.created_at.localeCompare(b.created_at)
    );
    const times: Record<number, string> = {};
    PIPELINE.forEach((step, i) => {
        if (active < 0 || i > active) return;
        const ev = sorted.find((e) => PIPELINE.indexOf(e.para) >= i);
        if (ev) times[i] = formatEventStamp(ev.created_at, refYear);
    });

    return { cancelled, active, delivered, times };
}

export function canAdvance(status: PedidoStatusValue): boolean {
    return status !== "entregue" && status !== "cancelado";
}

export function canRetreat(status: PedidoStatusValue): boolean {
    return status !== "confirmado" && status !== "cancelado";
}

export function nextStatus(status: PedidoStatusValue): PedidoStatusValue | null {
    const index = PIPELINE.indexOf(status);
    if (index === -1 || index === PIPELINE.length - 1) return null;
    return PIPELINE[index + 1];
}

export function prevStatus(status: PedidoStatusValue): PedidoStatusValue | null {
    const index = PIPELINE.indexOf(status);
    if (index <= 0) return null;
    return PIPELINE[index - 1];
}

const MONTHS = ["jan", "fev", "mar", "abr", "mai", "jun", "jul", "ago", "set", "out", "nov", "dez"];

/** Ano corrente → "28 mai"; ano diferente → "28/05/2025". */
export function formatShortDate(iso: string, refYear: number): string {
    const d = new Date(iso);
    const day = String(d.getDate()).padStart(2, "0");

    if (d.getFullYear() === refYear) {
        return `${day} ${MONTHS[d.getMonth()]}`;
    }

    const month = String(d.getMonth() + 1).padStart(2, "0");
    return `${day}/${month}/${d.getFullYear()}`;
}

/** `formatShortDate` + " · HH:mm" → "28 mai · 14:32". */
export function formatEventStamp(iso: string, refYear: number): string {
    const d = new Date(iso);
    const hh = String(d.getHours()).padStart(2, "0");
    const mm = String(d.getMinutes()).padStart(2, "0");
    return `${formatShortDate(iso, refYear)} · ${hh}:${mm}`;
}
