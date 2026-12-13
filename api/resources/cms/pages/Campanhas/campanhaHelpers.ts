import {
    AgendamentoTipo,
    AlvoModo,
    CanalCampanha,
} from "./campanhaForm";

export type CampanhaRow = {
    id: number;
    titulo: string;
    corpo: string;
    imagem: string | null;
    link_produto: string | null;
    link_promocao: string | null;
    cupom_id: number | null;
    cupom?: { id: number; codigo: string } | null;
    canais: CanalCampanha[];
    alvo_modo: AlvoModo;
    alvo_segmentos: number[] | null;
    agendamento_tipo: AgendamentoTipo;
    agendado_para: string | null;
    status: StatusCampanha;
    enviada_em?: string | null;
    envio_total?: number;
    envio_aceitos?: number;
    envio_erros?: number;
};

export type StatusCampanha = "rascunho" | "enviando" | "enviada" | "falhou";

const STATUS: Record<StatusCampanha, { rotulo: string; estilo: "warning" | "info" | "success" | "danger" }> = {
    rascunho: { rotulo: "Rascunho", estilo: "warning" },
    enviando: { rotulo: "Enviando", estilo: "info" },
    enviada: { rotulo: "Enviada", estilo: "success" },
    falhou: { rotulo: "Falhou", estilo: "danger" },
};

export const statusCampanha = (status: string) =>
    STATUS[status as StatusCampanha] ?? { rotulo: status, estilo: "info" as const };

// Envio (#102): só o canal "notificações no app" envia; WhatsApp ainda não.
export const avisoDeCanal = (canais: CanalCampanha[] | null | undefined): string | null => {
    if (!canais?.includes("notificacoes")) return "Envio por WhatsApp não disponível.";
    if (canais.includes("whatsapp"))
        return "Só a notificação no app será enviada: envio por WhatsApp não disponível.";
    return null;
};

export const podeEnviar = (row: Pick<CampanhaRow, "status" | "canais">) =>
    row.status === "rascunho" && !!row.canais?.includes("notificacoes");

export const aparelhos = (n: number) => (n === 1 ? "1 aparelho" : `${n} aparelhos`);

// Instante gravado pelo servidor (UTC, ex. enviada_em) no horário de Brasília: "13/12/2026 12:00".
export const formatarInstante = (iso: string | null | undefined): string => {
    if (!iso) return "—";
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return "—";
    return d.toLocaleString("pt-BR", { timeZone: "America/Sao_Paulo", dateStyle: "short", timeStyle: "short" }).replace(",", "");
};

// "250 aparelhos · 248 aceitos · 2 com erro" (aceitos pelo serviço de notificações, não "entregues").
export const descreverEnvio = (row: Pick<CampanhaRow, "envio_total" | "envio_aceitos" | "envio_erros">): string => {
    const total = row.envio_total ?? 0;
    const erros = row.envio_erros ?? 0;
    return `${aparelhos(total)} · ${row.envio_aceitos ?? 0} aceitos${erros ? ` · ${erros} com erro` : ""}`;
};

/** Opções da confirmação do envio (SweetAlert): foco em Cancelar, como a confirmação em massa (#99). */
export const AVISO_NAO_SALVO =
    "Há alterações não salvas no formulário: o envio usa a última versão salva. Salve antes de enviar.";

export function confirmacaoDeEnvio(titulo: string, total: number, editado = false) {
    return {
        title: `Enviar para ${aparelhos(total)}?`,
        text:
            (editado ? `${AVISO_NAO_SALVO} ` : "") +
            `A campanha "${titulo}" vai como notificação no app em até 1 minuto. Depois de enviada, ela não pode ser editada nem enviada de novo.`,
        icon: "warning" as const,
        showCancelButton: true,
        focusCancel: true,
        reverseButtons: true,
        buttonsStyling: false,
        customClass: {
            actions: "campanhas__swal-acoes",
            confirmButton: "button button--primary",
            cancelButton: "button button--default",
        },
        confirmButtonText: "Sim, enviar",
        cancelButtonText: "Cancelar",
        showLoaderOnConfirm: true,
    };
}

export const resultadoDoTeste = (r: { aparelhos: number; aceitos: number; erros: number }): string =>
    `Teste enviado para ${aparelhos(r.aparelhos)}: ${r.aceitos} aceito${r.aceitos === 1 ? "" : "s"}` +
    (r.erros ? `, ${r.erros} com erro` : "") +
    ".";

export const CANAIS: { valor: CanalCampanha; rotulo: string }[] = [
    { valor: "whatsapp", rotulo: "WhatsApp" },
    { valor: "notificacoes", rotulo: "Notificações no app" },
];

export const ALVOS: { valor: AlvoModo; rotulo: string }[] = [
    { valor: "segmento", rotulo: "Por segmento" },
    { valor: "global", rotulo: "Todos (global)" },
    { valor: "fora_de_segmento", rotulo: "Fora de qualquer segmento" },
];

export const AGENDAMENTOS: { valor: AgendamentoTipo; rotulo: string }[] = [
    { valor: "pontual", rotulo: "Envio único" },
    { valor: "recorrente", rotulo: "Recorrente" },
];

// Vocabulário do usuário (ADR 0017): "notificação no app", nunca "push"/"FCM".
export const rotuloCanal = (canal: CanalCampanha): string =>
    CANAIS.find((c) => c.valor === canal)?.rotulo ?? canal;

export const rotuloAlvo = (modo: AlvoModo): string =>
    ALVOS.find((a) => a.valor === modo)?.rotulo ?? modo;

export const rotuloAgendamento = (tipo: AgendamentoTipo): string =>
    AGENDAMENTOS.find((a) => a.valor === tipo)?.rotulo ?? tipo;

// Célula "Canais" da listagem: "WhatsApp · Notificações no app".
export const descreverCanais = (
    canais: CanalCampanha[] | null | undefined
): string => {
    if (!canais || canais.length === 0) return "Nenhum canal";
    return canais.map(rotuloCanal).join(" · ");
};

// Texto livre "1, 2, 3" -> [1, 2, 3]: só inteiros positivos, sem duplicatas,
// na ordem digitada. Ponte entre o input de ids e o array do payload/schema.
export const parseSegmentIds = (texto: string | null | undefined): number[] => {
    if (!texto) return [];

    const vistos = new Set<number>();
    const ids: number[] = [];

    for (const parte of texto.split(",")) {
        const limpo = parte.trim();
        if (limpo === "") continue;
        if (!/^\d+$/.test(limpo)) continue;
        const n = Number(limpo);
        if (n <= 0 || vistos.has(n)) continue;
        vistos.add(n);
        ids.push(n);
    }

    return ids;
};

export const formatSegmentIds = (
    ids: number[] | null | undefined
): string => (ids && ids.length > 0 ? ids.join(", ") : "");

// "2026-08-01T09:00:00.000000Z" (ou "2026-08-01 09:00:00") -> "2026-08-01T09:00"
// para popular o input datetime-local ao editar.
export const isoParaDatetimeLocal = (
    iso: string | null | undefined
): string => {
    if (!iso) return "";
    // Aceita tanto "T" quanto espaço como separador de data/hora.
    const normalizado = iso.replace(" ", "T");
    return normalizado.slice(0, 16);
};

// "2026-08-01T09:00" / ISO completo -> "01/08/2026 09:00". "—" quando não há
// data. Parse manual (sem Date/locale) para não deslocar o horário de parede
// gravado por timezone nem herdar a vírgula do Intl.
export const formatarDataHora = (iso: string | null | undefined): string => {
    if (!iso) return "—";
    const m = iso
        .replace(" ", "T")
        .match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
    if (!m) return "—";
    const [, ano, mes, dia, hora, min] = m;
    return `${dia}/${mes}/${ano} ${hora}:${min}`;
};

// Frase de agendamento para a listagem e a prévia: "Envio único · 01/08/2026
// 09:00", "Envio único · sem data", "Recorrente".
export const descreverAgendamento = (dados: {
    agendamento_tipo: AgendamentoTipo;
    agendado_para?: string | null;
}): string => {
    if (dados.agendamento_tipo === "recorrente") {
        return "Recorrente";
    }

    return dados.agendado_para
        ? `Envio único · ${formatarDataHora(dados.agendado_para)}`
        : "Envio único · sem data";
};

// Alvo legível para a listagem/prévia: no modo segmento inclui a contagem de
// ids ("Por segmento · 2 segmento(s)"); global/fora não dependem de ids.
export const descreverAlvo = (dados: {
    alvo_modo: AlvoModo;
    alvo_segmentos?: number[] | null;
}): string => {
    if (dados.alvo_modo !== "segmento") return rotuloAlvo(dados.alvo_modo);

    const total = dados.alvo_segmentos?.length ?? 0;
    return `Por segmento · ${total} segmento${total === 1 ? "" : "s"}`;
};

// PUT reenvia o objeto completo (CampanhaRequest exige os campos a cada update).
// Reusa a linha da listagem para o toggle/reenvio sem reabrir o form.
export const montarPayloadCampanha = (row: CampanhaRow) => ({
    titulo: row.titulo,
    corpo: row.corpo,
    imagem: row.imagem,
    link_produto: row.link_produto,
    link_promocao: row.link_promocao,
    cupom_id: row.cupom_id,
    canais: row.canais,
    alvo_modo: row.alvo_modo,
    alvo_segmentos: row.alvo_segmentos ?? [],
    agendamento_tipo: row.agendamento_tipo,
    agendado_para: row.agendado_para
        ? isoParaDatetimeLocal(row.agendado_para)
        : null,
});
