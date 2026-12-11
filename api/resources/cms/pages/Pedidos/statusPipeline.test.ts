import { describe, expect, it } from "vitest";
import {
    canAdvance,
    canRetreat,
    derivePipeline,
    nextStatus,
    prevStatus,
    StatusEvento,
} from "./statusPipeline";

const REF_YEAR = 2026;

const evento = (
    para: StatusEvento["para"],
    created_at: string,
    de: StatusEvento["de"] = null
): StatusEvento => ({
    de,
    para,
    created_at,
});

describe("derivePipeline", () => {
    it("confirmado_mapeia_para_passo_0_nao_entregue", () => {
        const view = derivePipeline("confirmado", [], REF_YEAR);
        expect(view.active).toBe(0);
        expect(view.delivered).toBe(false);
        expect(view.cancelled).toBe(false);
    });

    it("em_separacao_mapeia_para_passo_1", () => {
        const view = derivePipeline("em_separacao", [], REF_YEAR);
        expect(view.active).toBe(1);
    });

    it("separado_mapeia_para_passo_2", () => {
        const view = derivePipeline("separado", [], REF_YEAR);
        expect(view.active).toBe(2);
    });

    it("entregue_mapeia_para_passo_3_e_delivered_true", () => {
        const view = derivePipeline("entregue", [], REF_YEAR);
        expect(view.active).toBe(3);
        expect(view.delivered).toBe(true);
    });

    it("cancelado_fica_off_pipeline_active_menos_1_e_cancelled_true", () => {
        const view = derivePipeline("cancelado", [], REF_YEAR);
        expect(view.active).toBe(-1);
        expect(view.cancelled).toBe(true);
    });

    it("times_deriva_do_evento_de_nascimento_para_o_passo_0", () => {
        const eventos = [evento("confirmado", "2026-05-28T14:32:00")];
        const view = derivePipeline("confirmado", eventos, REF_YEAR);
        expect(view.times[0]).toBe("28 mai · 14:32");
    });

    it("times_usa_o_primeiro_evento_quando_status_e_revisitado", () => {
        const eventos = [
            evento("confirmado", "2026-05-01T09:00:00"),
            evento("separado", "2026-05-02T10:00:00", "confirmado"),
            evento("em_separacao", "2026-05-03T11:00:00", "separado"),
            evento("separado", "2026-05-04T12:00:00", "em_separacao"),
        ];
        const view = derivePipeline("separado", eventos, REF_YEAR);
        expect(view.times[2]).toBe("02 mai · 10:00");
    });

    it("passo_pulado_herda_a_data_do_evento_que_o_ultrapassou", () => {
        const eventos = [
            evento("confirmado", "2026-05-01T09:00:00"),
            evento("separado", "2026-05-02T10:00:00", "confirmado"),
        ];
        const view = derivePipeline("separado", eventos, REF_YEAR);
        // em_separacao foi pulado, mas concluiu junto com o salto para separado
        expect(view.times[1]).toBe("02 mai · 10:00");
        expect(view.times[2]).toBe("02 mai · 10:00");
        expect(view.active).toBe(2);
    });

    it("entregue_direto_preenche_a_data_em_todos_os_passos", () => {
        const eventos = [evento("entregue", "2026-08-16T16:33:00")];
        const view = derivePipeline("entregue", eventos, REF_YEAR);
        expect(view.times[0]).toBe("16 ago · 16:33");
        expect(view.times[1]).toBe("16 ago · 16:33");
        expect(view.times[2]).toBe("16 ago · 16:33");
        expect(view.times[3]).toBe("16 ago · 16:33");
    });

    it("nao_preenche_data_em_passos_ainda_nao_alcancados", () => {
        const eventos = [evento("confirmado", "2026-05-01T09:00:00")];
        const view = derivePipeline("confirmado", eventos, REF_YEAR);
        expect(view.times[1]).toBeUndefined();
        expect(view.times[2]).toBeUndefined();
        expect(view.times[3]).toBeUndefined();
    });

    it("historico_vazio_gera_times_vazio", () => {
        const view = derivePipeline("confirmado", [], REF_YEAR);
        expect(view.times).toEqual({});
    });
});

describe("canAdvance", () => {
    it("canAdvance_false_em_entregue_e_cancelado_true_no_resto", () => {
        expect(canAdvance("confirmado")).toBe(true);
        expect(canAdvance("em_separacao")).toBe(true);
        expect(canAdvance("separado")).toBe(true);
        expect(canAdvance("entregue")).toBe(false);
        expect(canAdvance("cancelado")).toBe(false);
    });
});

describe("canRetreat", () => {
    it("canRetreat_false_em_confirmado_e_cancelado_true_no_resto", () => {
        expect(canRetreat("confirmado")).toBe(false);
        expect(canRetreat("em_separacao")).toBe(true);
        expect(canRetreat("separado")).toBe(true);
        expect(canRetreat("entregue")).toBe(true);
        expect(canRetreat("cancelado")).toBe(false);
    });
});

describe("nextStatus", () => {
    it("nextStatus_avanca_um_passo_e_null_em_entregue", () => {
        expect(nextStatus("confirmado")).toBe("em_separacao");
        expect(nextStatus("separado")).toBe("entregue");
        expect(nextStatus("entregue")).toBeNull();
    });
});

describe("prevStatus", () => {
    it("prevStatus_retrocede_um_passo_e_null_em_confirmado", () => {
        expect(prevStatus("em_separacao")).toBe("confirmado");
        expect(prevStatus("entregue")).toBe("separado");
        expect(prevStatus("confirmado")).toBeNull();
    });
});

describe("cancelado", () => {
    it("de_cancelado_nextStatus_e_prevStatus_sao_null", () => {
        expect(nextStatus("cancelado")).toBeNull();
        expect(prevStatus("cancelado")).toBeNull();
    });
});
