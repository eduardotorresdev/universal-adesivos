import { describe, expect, it } from "vitest";
import {
    camposParaGrupos,
    erroDasVariacoes,
    gruposParaCampos,
    separarValores,
    totalDeCombinacoes,
} from "./produtoVariacoes";

describe("produtoVariacoes", () => {
    it("separa opções por vírgula, aparando e tirando vazios e repetidos", () => {
        expect(separarValores(" KS, ES ,KS,, KSR ")).toEqual(["KS", "ES", "KSR"]);
    });

    it("monta as linhas do form a partir do produto e completa com vazias", () => {
        expect(
            gruposParaCampos([{ nome: "Modelo", valores: ["KS", "ES"] }])
        ).toEqual([
            { nome: "Modelo", valores: "KS, ES" },
            { nome: "", valores: "" },
            { nome: "", valores: "" },
        ]);
        expect(gruposParaCampos(null)).toHaveLength(3);
    });

    it("manda para a API só os grupos preenchidos", () => {
        expect(
            camposParaGrupos([
                { nome: " Cor ", valores: "Azul, Preto" },
                { nome: "", valores: "  " },
            ])
        ).toEqual([{ nome: "Cor", valores: ["Azul", "Preto"] }]);
    });

    it("aponta a linha incompleta", () => {
        expect(erroDasVariacoes([{ nome: "Cor", valores: "" }])).toContain("Cor");
        expect(erroDasVariacoes([{ nome: "", valores: "Azul" }])).toContain("nome");
        expect(erroDasVariacoes([{ nome: "Cor", valores: "Azul" }])).toBeNull();
    });

    it("conta as combinações da grade", () => {
        expect(
            totalDeCombinacoes([
                { nome: "Modelo", valores: "KS, ES" },
                { nome: "Cor", valores: "Azul, Preto, Prata" },
            ])
        ).toBe(6);
        expect(totalDeCombinacoes([{ nome: "", valores: "" }])).toBe(0);
    });
});
