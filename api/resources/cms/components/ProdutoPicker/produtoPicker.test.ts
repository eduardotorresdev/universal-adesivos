import { describe, expect, it } from "vitest";
import {
    concatenarPagina,
    deveBuscar,
    PRODUTO_PICKER_MIN_CHARS,
} from "./produtoPicker";

describe("deveBuscar", () => {
    it("picker_so_busca_a_partir_de_3_chars", () => {
        expect(deveBuscar("ad")).toBe(false);
        expect(deveBuscar("ade")).toBe(true);
    });

    it("ignora espacos nas pontas ao contar caracteres", () => {
        expect(deveBuscar("  ad  ")).toBe(false);
        expect(deveBuscar("  ade  ")).toBe(true);
    });

    it("expoe o threshold usado", () => {
        expect(PRODUTO_PICKER_MIN_CHARS).toBe(3);
    });
});

describe("concatenarPagina", () => {
    it("picker_ver_mais_concatena_pagina", () => {
        const pagina1 = [{ id: 1, title: "A" }];
        const pagina2 = [{ id: 2, title: "B" }];

        expect(concatenarPagina(pagina1, pagina2)).toEqual([
            { id: 1, title: "A" },
            { id: 2, title: "B" },
        ]);
    });

    it("nao muta o array original", () => {
        const pagina1 = [{ id: 1, title: "A" }];
        concatenarPagina(pagina1, [{ id: 2, title: "B" }]);

        expect(pagina1).toEqual([{ id: 1, title: "A" }]);
    });
});
