import { describe, expect, it } from "vitest";
import {
    alternarSegmentoId,
    extrairSegmentoIdsAtuais,
    extrairSegmentosHerdados,
} from "./produtoSegmentos";

describe("alternarSegmentoId", () => {
    it("adiciona quando ainda nao selecionado", () => {
        expect(alternarSegmentoId([1, 2], 3)).toEqual([1, 2, 3]);
    });

    it("remove quando ja selecionado", () => {
        expect(alternarSegmentoId([1, 2, 3], 2)).toEqual([1, 3]);
    });

    it("lista vazia mais um id vira selecao unica", () => {
        expect(alternarSegmentoId([], 5)).toEqual([5]);
    });

    it("nao muta o array original", () => {
        const original = [1, 2];
        alternarSegmentoId(original, 3);
        expect(original).toEqual([1, 2]);
    });
});

describe("extrairSegmentoIdsAtuais", () => {
    it("le os ids quando a relacao vem carregada", () => {
        expect(
            extrairSegmentoIdsAtuais({
                segmentos: [{ id: 1, nome: "VIP" }, { id: 4, nome: "B2B" }],
            })
        ).toEqual([1, 4]);
    });

    it("produto_sem_relacao_carregada_nao_quebra_e_devolve_vazio", () => {
        expect(extrairSegmentoIdsAtuais({ title: "Adesivo" })).toEqual([]);
    });

    it("produto_nulo_devolve_vazio", () => {
        expect(extrairSegmentoIdsAtuais(null)).toEqual([]);
    });

    it("ignora entradas sem id valido", () => {
        expect(
            extrairSegmentoIdsAtuais({
                segmentos: [{ id: 1 }, { nome: "sem id" }, "invalido"],
            })
        ).toEqual([1]);
    });
});

describe("extrairSegmentosHerdados", () => {
    it("devolve só os herdados de categoria, com o nome da categoria", () => {
        expect(
            extrairSegmentosHerdados({
                segmentos: [
                    { id: 1, origem: "manual", via_categoria: null },
                    { id: 2, origem: "categoria", via_categoria: "Faixas" },
                ],
            })
        ).toEqual({ 2: "Faixas" });
    });

    it("tolera payload sem segmentos", () => {
        expect(extrairSegmentosHerdados(null)).toEqual({});
        expect(extrairSegmentosHerdados({})).toEqual({});
    });
});
