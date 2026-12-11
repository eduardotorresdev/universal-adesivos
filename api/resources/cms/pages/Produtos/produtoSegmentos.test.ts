import { describe, expect, it } from "vitest";
import {
    alternarSegmentoId,
    extrairSegmentoIdsAtuais,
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
