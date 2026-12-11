import { describe, expect, it } from "vitest";
import {
    CLIENTE_PICKER_MIN_CHARS,
    concatenarPaginaClientes,
    deveBuscarCliente,
} from "./clientePicker";

describe("deveBuscarCliente", () => {
    it("picker_so_busca_a_partir_de_3_chars", () => {
        expect(deveBuscarCliente("an")).toBe(false);
        expect(deveBuscarCliente("ana")).toBe(true);
    });

    it("ignora espacos nas pontas ao contar caracteres", () => {
        expect(deveBuscarCliente("  an  ")).toBe(false);
        expect(deveBuscarCliente("  ana  ")).toBe(true);
    });

    it("expoe o threshold usado", () => {
        expect(CLIENTE_PICKER_MIN_CHARS).toBe(3);
    });
});

describe("concatenarPaginaClientes", () => {
    it("picker_ver_mais_concatena_pagina", () => {
        const pagina1 = [{ id: 1, nome: "Ana", email: "ana@example.com" }];
        const pagina2 = [{ id: 2, nome: "Bia", email: "bia@example.com" }];

        expect(concatenarPaginaClientes(pagina1, pagina2)).toEqual([
            ...pagina1,
            ...pagina2,
        ]);
    });

    it("nao muta o array original", () => {
        const pagina1 = [{ id: 1, nome: "Ana", email: "ana@example.com" }];
        concatenarPaginaClientes(pagina1, [
            { id: 2, nome: "Bia", email: "bia@example.com" },
        ]);

        expect(pagina1).toEqual([{ id: 1, nome: "Ana", email: "ana@example.com" }]);
    });
});
