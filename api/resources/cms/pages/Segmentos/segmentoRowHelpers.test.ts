import { describe, expect, it } from "vitest";
import {
    descreverClientes,
    descreverProdutos,
    ehErroSegmentoComProdutoVinculado,
    montarPayloadToggleAtivo,
    SegmentoRow,
} from "./segmentoRowHelpers";

const row: SegmentoRow = {
    id: 1,
    nome: "VIP",
    ativo: true,
    clientes_count: 3,
    produtos_count: 1,
};

describe("montarPayloadToggleAtivo", () => {
    it("inverte o ativo mantendo o nome", () => {
        expect(montarPayloadToggleAtivo(row)).toEqual({
            nome: "VIP",
            ativo: false,
        });
    });

    it("reativa quando o segmento estava inativo", () => {
        expect(
            montarPayloadToggleAtivo({ ...row, ativo: false })
        ).toEqual({ nome: "VIP", ativo: true });
    });
});

describe("descreverClientes", () => {
    it("plural_contagem_clientes", () => {
        expect(descreverClientes(row)).toBe("3 clientes");
        expect(descreverClientes({ ...row, clientes_count: 1 })).toBe(
            "1 cliente"
        );
        expect(descreverClientes({ ...row, clientes_count: 0 })).toBe(
            "0 clientes"
        );
    });

    it("contagem_ausente_vira_travessao_e_nao_falso_zero", () => {
        expect(descreverClientes({ ...row, clientes_count: undefined })).toBe(
            "—"
        );
        expect(descreverClientes({ ...row, clientes_count: null })).toBe("—");
    });
});

describe("descreverProdutos", () => {
    it("plural_contagem_produtos", () => {
        expect(descreverProdutos(row)).toBe("1 produto");
        expect(descreverProdutos({ ...row, produtos_count: 5 })).toBe(
            "5 produtos"
        );
    });
});

describe("ehErroSegmentoComProdutoVinculado", () => {
    it("reconhece_409_como_bloqueio_de_exclusao", () => {
        expect(ehErroSegmentoComProdutoVinculado(409)).toBe(true);
        expect(ehErroSegmentoComProdutoVinculado(422)).toBe(false);
        expect(ehErroSegmentoComProdutoVinculado(undefined)).toBe(false);
    });
});
