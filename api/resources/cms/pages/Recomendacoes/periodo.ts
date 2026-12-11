export type PeriodoPreset = "7" | "30" | "90" | "tudo";

export const PERIODO_OPCOES: { valor: PeriodoPreset; label: string }[] = [
    { valor: "7", label: "7 dias" },
    { valor: "30", label: "30 dias" },
    { valor: "90", label: "90 dias" },
    { valor: "tudo", label: "Tudo" },
];

const iso = (data: Date): string => data.toISOString().slice(0, 10);

/**
 * Traduz um preset em `{ de, ate }` (YYYY-MM-DD) para o endpoint de métricas.
 * "tudo" devolve nulos (sem filtro). `hoje` é injetável para deixar puro/testável.
 */
export const intervaloDoPreset = (
    preset: PeriodoPreset,
    hoje: Date = new Date()
): { de: string | null; ate: string | null } => {
    if (preset === "tudo") return { de: null, ate: null };

    const dias = Number(preset);
    const de = new Date(hoje);
    de.setDate(de.getDate() - (dias - 1));

    return { de: iso(de), ate: iso(hoje) };
};
