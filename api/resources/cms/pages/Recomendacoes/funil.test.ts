import { describe, expect, it } from "vitest";
import { formatarDiaBR, formatarTaxa, taxaConversaoDia } from "./funil";

describe("formatarTaxa", () => {
    it("metricas_taxa_null_exibe_traco", () => {
        expect(formatarTaxa(null)).toBe("—");
    });

    it("formata a taxa como percentual pt-BR com uma casa decimal", () => {
        expect(formatarTaxa(0.6)).toBe("60,0%");
        expect(formatarTaxa(0.25)).toBe("25,0%");
        expect(formatarTaxa(1)).toBe("100,0%");
        expect(formatarTaxa(0)).toBe("0,0%");
    });
});

describe("formatarDiaBR", () => {
    it("converte ISO para DD/MM/AAAA", () => {
        expect(formatarDiaBR("2026-07-03")).toBe("03/07/2026");
    });
});

describe("taxaConversaoDia", () => {
    const dia = (vista: number, conversao: number) => ({
        dia: "2026-07-03",
        disparo: 0,
        servida: 0,
        vista,
        conversao,
    });

    it("é conversão / vista", () => {
        expect(taxaConversaoDia(dia(50, 10))).toBeCloseTo(0.2);
    });

    it("é null quando não houve vista (sem divisão por zero)", () => {
        expect(taxaConversaoDia(dia(0, 0))).toBeNull();
    });
});
