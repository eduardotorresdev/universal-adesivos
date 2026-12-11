import { describe, expect, it } from "vitest";
import {
    avisoDeCodigo,
    camposParaVariantes,
    CORES_COMUNS,
    erroDasVariantes,
    montarCombinacoes,
    rotuloDaVariante,
    tomDaCor,
    trocarCor,
    novaVariante,
    totalDeCores,
    variantesParaCampos,
} from "./produtoVariantes";

const linha = (versao: string, cor: string, hex = "#d92828") => ({ versao, cor, hex });

describe("produtoVariantes", () => {
    it("ignora linha vazia e aceita versão sem cor e cor sem versão", () => {
        expect(
            camposParaVariantes([novaVariante(), linha("KSS", ""), linha("", "Azul", "#2367d1")])
        ).toEqual([
            { versao: "KSS", cor: null },
            { versao: null, cor: { nome: "Azul", hex: "#2367d1" } },
        ]);
    });

    it("conta cores distintas sem diferenciar caixa e limita a 5", () => {
        const seis = ["A", "B", "C", "D", "E", "F"].map((c) => linha("KS", c));
        expect(totalDeCores([linha("KS", "Azul"), linha("ES", "azul")])).toBe(1);
        expect(erroDasVariantes(seis)).toContain("no máximo 5 cores");
        expect(erroDasVariantes(seis.slice(0, 5))).toBeNull();
    });

    it("exige escolher o tom da cor antes de salvar", () => {
        expect(erroDasVariantes([linha("KS", "Azul", "")])).toContain('Escolha o tom da cor "Azul"');
        expect(erroDasVariantes([linha("KS", "", "")])).toBeNull();
    });

    it("recarrega o produto salvo nas linhas do form", () => {
        expect(
            variantesParaCampos([{ versao: "KS", cor: { nome: "Vermelha", hex: "#d92828" } }, { versao: null, cor: null }])
        ).toEqual([linha("KS", "Vermelha"), { versao: "", cor: "", hex: "" }]);
        expect(variantesParaCampos(null)).toEqual([]);
    });

    it("avisa quando o código já é usado, sem bloquear", () => {
        expect(avisoDeCodigo([])).toBeNull();
        expect(avisoDeCodigo([{ id: 7, title: "Faixa Titan" }])).toContain("Faixa Titan (#7)");
    });
});

describe("montar combinações", () => {
    const vermelha = { nome: "Vermelha", hex: "#d92828" };
    const preta = { nome: "Preta", hex: "#111111" };

    it("cruza versões e cores e mantém o que já existia, sem repetir", () => {
        const linhas = montarCombinacoes("KS, ES", [vermelha, preta], [linha("KS", "Vermelha"), novaVariante()]);
        expect(linhas.map(rotuloDaVariante)).toEqual([
            "KS / Vermelha",
            "KS / Preta",
            "ES / Vermelha",
            "ES / Preta",
        ]);
        expect(linhas[1].hex).toBe("#111111");
    });

    it("aceita só versões ou só cores, e nada vira nada", () => {
        expect(montarCombinacoes("KS; ES", []).map(rotuloDaVariante)).toEqual(["KS", "ES"]);
        expect(montarCombinacoes("", [preta]).map(rotuloDaVariante)).toEqual(["Preta"]);
        expect(montarCombinacoes(" , ", [])).toEqual([]);
    });

    it("acha o tom pelo nome: primeiro o do produto, depois o das cores comuns", () => {
        expect(tomDaCor("preto")).toBe(CORES_COMUNS[0].hex);
        expect(tomDaCor("Vermelha", [linha("KS", "vermelho", "#aa0000")])).toBe("#aa0000");
        expect(tomDaCor("Grafite")).toBeNull();
        expect(tomDaCor("")).toBeNull();
    });

    it("o tom acompanha o nome até alguém escolher um tom à mão", () => {
        const auto = trocarCor(novaVariante(), "Azul");
        expect(auto).toEqual({ versao: "", cor: "Azul", hex: "#2367d1" });
        expect(trocarCor(auto, "Verde").hex).toBe("#2e9e4f");
        expect(trocarCor(auto, "Grafite").hex).toBe("");
        expect(trocarCor({ ...auto, hex: "#123456" }, "Verde").hex).toBe("#123456");
    });
});
