export type Taxas = {
    servida_disparo: number | null;
    vista_servida: number | null;
    conversao_vista: number | null;
};

export type Funil = {
    disparo: number;
    servida: number;
    vista: number;
    conversao: number;
    taxas: Taxas;
    headline: number | null;
};

export type SerieDia = {
    dia: string;
    disparo: number;
    servida: number;
    vista: number;
    conversao: number;
};

// taxa null (denominador 0) exibe travessão, nunca "0%" nem NaN
export const formatarTaxa = (taxa: number | null): string =>
    taxa === null ? "—" : `${(taxa * 100).toFixed(1).replace(".", ",")}%`;

// "2026-07-03" -> "03/07/2026" (padrão brasileiro). Sem Date pra não sofrer
// deslocamento de fuso — a API já entrega a data local do evento.
export const formatarDiaBR = (dia: string): string => {
    const [ano, mes, d] = dia.split("-");
    return `${d}/${mes}/${ano}`;
};

// Taxa de conversão do dia (conversão / vista); null quando não houve vista.
export const taxaConversaoDia = (dia: SerieDia): number | null =>
    dia.vista === 0 ? null : dia.conversao / dia.vista;
