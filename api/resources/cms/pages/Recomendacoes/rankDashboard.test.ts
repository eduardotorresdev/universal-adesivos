import { describe, expect, it } from "vitest";
import { topPorConversao } from "./rankDashboard";
import { Funil } from "./funil";

const linha = (conversao: number, headline: number | null): Funil => ({
    disparo: 100,
    servida: 80,
    vista: 50,
    conversao,
    taxas: { servida_disparo: null, vista_servida: null, conversao_vista: headline },
    headline,
});

describe("topPorConversao", () => {
    it("ordena por conversão desc e corta no limite", () => {
        const linhas = [linha(3, 0.1), linha(9, 0.2), linha(6, 0.3)];
        const top = topPorConversao(linhas, 2);
        expect(top.map((l) => l.conversao)).toEqual([9, 6]);
    });

    it("desempata conversão igual pela taxa headline", () => {
        const linhas = [linha(5, 0.1), linha(5, 0.4)];
        expect(topPorConversao(linhas)[0].headline).toBe(0.4);
    });

    it("não muta o array original", () => {
        const linhas = [linha(1, 0.1), linha(9, 0.2)];
        topPorConversao(linhas);
        expect(linhas.map((l) => l.conversao)).toEqual([1, 9]);
    });
});
