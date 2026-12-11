import { describe, expect, it } from "vitest";
import {
    descreverAgendamento,
    descreverAlvo,
    descreverCanais,
    formatSegmentIds,
    formatarDataHora,
    isoParaDatetimeLocal,
    montarPayloadCampanha,
    parseSegmentIds,
    rotuloAlvo,
    rotuloCanal,
    CampanhaRow,
} from "./campanhaHelpers";

describe("rotuloCanal", () => {
    it("usa o vocabulário do usuário (notificação no app, não push)", () => {
        expect(rotuloCanal("whatsapp")).toBe("WhatsApp");
        expect(rotuloCanal("notificacoes")).toBe("Notificações no app");
    });
});

describe("descreverCanais", () => {
    it("junta os canais com separador", () => {
        expect(descreverCanais(["whatsapp", "notificacoes"])).toBe(
            "WhatsApp · Notificações no app"
        );
    });

    it("lista vazia ou nula vira 'Nenhum canal'", () => {
        expect(descreverCanais([])).toBe("Nenhum canal");
        expect(descreverCanais(null)).toBe("Nenhum canal");
    });
});

describe("rotuloAlvo / descreverAlvo", () => {
    it("rotula os três modos", () => {
        expect(rotuloAlvo("global")).toBe("Todos (global)");
        expect(rotuloAlvo("fora_de_segmento")).toBe(
            "Fora de qualquer segmento"
        );
        expect(rotuloAlvo("segmento")).toBe("Por segmento");
    });

    it("no modo segmento inclui a contagem de segmentos", () => {
        expect(
            descreverAlvo({ alvo_modo: "segmento", alvo_segmentos: [1, 2] })
        ).toBe("Por segmento · 2 segmentos");
        expect(
            descreverAlvo({ alvo_modo: "segmento", alvo_segmentos: [1] })
        ).toBe("Por segmento · 1 segmento");
        expect(
            descreverAlvo({ alvo_modo: "segmento", alvo_segmentos: null })
        ).toBe("Por segmento · 0 segmentos");
    });

    it("global/fora não citam segmentos", () => {
        expect(descreverAlvo({ alvo_modo: "global" })).toBe("Todos (global)");
    });
});

describe("parseSegmentIds", () => {
    it("converte texto separado por vírgula em ids únicos e ordenados na digitação", () => {
        expect(parseSegmentIds("1, 2, 3")).toEqual([1, 2, 3]);
    });

    it("ignora vazios, não-numéricos, zero/negativos e duplicatas", () => {
        expect(parseSegmentIds("1, , abc, 2, 2, 0, -3")).toEqual([1, 2]);
    });

    it("string vazia/nula vira lista vazia", () => {
        expect(parseSegmentIds("")).toEqual([]);
        expect(parseSegmentIds(null)).toEqual([]);
    });
});

describe("formatSegmentIds", () => {
    it("junta os ids com vírgula", () => {
        expect(formatSegmentIds([1, 2, 3])).toBe("1, 2, 3");
    });

    it("lista vazia/nula vira string vazia", () => {
        expect(formatSegmentIds([])).toBe("");
        expect(formatSegmentIds(null)).toBe("");
    });
});

describe("isoParaDatetimeLocal", () => {
    it("corta ISO completo para yyyy-MM-ddTHH:mm", () => {
        expect(isoParaDatetimeLocal("2026-08-01T09:00:00.000000Z")).toBe(
            "2026-08-01T09:00"
        );
    });

    it("aceita separador de espaço (formato do MySQL)", () => {
        expect(isoParaDatetimeLocal("2026-08-01 09:00:00")).toBe(
            "2026-08-01T09:00"
        );
    });

    it("nulo vira string vazia", () => {
        expect(isoParaDatetimeLocal(null)).toBe("");
    });
});

describe("formatarDataHora", () => {
    it("formata datetime-local para pt-BR", () => {
        expect(formatarDataHora("2026-08-01T09:00")).toBe("01/08/2026 09:00");
    });

    it("ausência de data vira travessão", () => {
        expect(formatarDataHora(null)).toBe("—");
        expect(formatarDataHora("")).toBe("—");
    });
});

describe("descreverAgendamento", () => {
    it("pontual com data mostra a data formatada", () => {
        expect(
            descreverAgendamento({
                agendamento_tipo: "pontual",
                agendado_para: "2026-08-01T09:00",
            })
        ).toBe("Envio único · 01/08/2026 09:00");
    });

    it("pontual sem data avisa 'sem data'", () => {
        expect(
            descreverAgendamento({
                agendamento_tipo: "pontual",
                agendado_para: null,
            })
        ).toBe("Envio único · sem data");
    });

    it("recorrente não cita data", () => {
        expect(
            descreverAgendamento({ agendamento_tipo: "recorrente" })
        ).toBe("Recorrente");
    });
});

describe("montarPayloadCampanha", () => {
    const row: CampanhaRow = {
        id: 1,
        titulo: "Campanha",
        corpo: "Mensagem",
        imagem: null,
        link_produto: null,
        link_promocao: null,
        cupom_id: 5,
        canais: ["whatsapp"],
        alvo_modo: "segmento",
        alvo_segmentos: [1, 2],
        agendamento_tipo: "pontual",
        agendado_para: "2026-08-01T09:00:00.000000Z",
        status: "rascunho",
    };

    it("reenvia os campos e normaliza a data para datetime-local", () => {
        const payload = montarPayloadCampanha(row);
        expect(payload.titulo).toBe("Campanha");
        expect(payload.cupom_id).toBe(5);
        expect(payload.canais).toEqual(["whatsapp"]);
        expect(payload.alvo_segmentos).toEqual([1, 2]);
        expect(payload.agendado_para).toBe("2026-08-01T09:00");
    });

    it("segmentos nulos viram lista vazia no payload", () => {
        const payload = montarPayloadCampanha({
            ...row,
            alvo_segmentos: null,
            agendado_para: null,
        });
        expect(payload.alvo_segmentos).toEqual([]);
        expect(payload.agendado_para).toBeNull();
    });
});
