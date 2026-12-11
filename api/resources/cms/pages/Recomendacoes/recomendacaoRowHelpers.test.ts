import { describe, expect, it } from "vitest";
import {
    descreverGatilho,
    montarPayloadPrioridade,
    montarPayloadToggleAtivo,
    RecomendacaoRow,
} from "./recomendacaoRowHelpers";

const baseRow = (overrides: Partial<RecomendacaoRow> = {}): RecomendacaoRow => ({
    id: 1,
    gatilho_tipo: "produto",
    produto_gatilho: { id: 10, title: "Capacete" },
    categoria_gatilho: null,
    produto_recomendado: { id: 20, title: "Luva" },
    prioridade: 0,
    ativo: true,
    ...overrides,
});

describe("descreverGatilho", () => {
    it("descreve gatilho de produto", () => {
        expect(descreverGatilho(baseRow())).toBe("Produto: Capacete");
    });

    it("descreve gatilho de categoria", () => {
        expect(
            descreverGatilho(
                baseRow({
                    gatilho_tipo: "categoria",
                    produto_gatilho: null,
                    categoria_gatilho: { id: 5, title: "Motos" },
                })
            )
        ).toBe("Categoria: Motos");
    });

    it("descreve gatilho global", () => {
        expect(
            descreverGatilho(
                baseRow({
                    gatilho_tipo: "global",
                    produto_gatilho: null,
                })
            )
        ).toBe("Global");
    });
});

describe("montarPayloadToggleAtivo", () => {
    it("listagem_toggle_ativo_faz_put_e_reflete", () => {
        const payload = montarPayloadToggleAtivo(baseRow({ ativo: true }));

        expect(payload.ativo).toBe(false);
        expect(payload.gatilho_tipo).toBe("produto");
        expect(payload.gatilho_produto_id).toBe(10);
        expect(payload.produto_recomendado_id).toBe(20);
    });

    it("inverte de inativo para ativo", () => {
        expect(montarPayloadToggleAtivo(baseRow({ ativo: false })).ativo).toBe(
            true
        );
    });

    it("nulls o gatilho_produto_id quando a regra e global", () => {
        const payload = montarPayloadToggleAtivo(
            baseRow({ gatilho_tipo: "global", produto_gatilho: null })
        );

        expect(payload.gatilho_produto_id).toBeNull();
        expect(payload.gatilho_categoria_id).toBeNull();
    });
});

describe("montarPayloadPrioridade", () => {
    it("aplica a nova prioridade preservando gatilho e ativo", () => {
        const payload = montarPayloadPrioridade(
            baseRow({ prioridade: 0, ativo: true }),
            7
        );

        expect(payload.prioridade).toBe(7);
        expect(payload.ativo).toBe(true);
        expect(payload.gatilho_produto_id).toBe(10);
        expect(payload.produto_recomendado_id).toBe(20);
    });
});
