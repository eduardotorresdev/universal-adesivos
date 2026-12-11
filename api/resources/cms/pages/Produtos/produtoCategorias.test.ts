import { beforeEach, describe, expect, it, vi } from "vitest";

vi.mock("@cms/api", () => ({ default: { get: vi.fn(), put: vi.fn() } }));

import api from "@cms/api";
import {
    alternarNo,
    gravarExtras,
    lerExtras,
    lerNos,
    montarEscolhas,
    No,
    opcoesDeCategoria,
    resumoDasMotos,
} from "./produtoCategorias";

const no = (id: number, grupo: string, title: string, parent_id: number | null = null, status_id = 1): No => ({
    id,
    grupo,
    title,
    parent_id,
    status_id,
});

const NOS = [
    no(67, "tipo", "Protetores"),
    no(1, "moto", "Honda"),
    no(51, "moto", "Biz", 1),
    no(61, "moto", "Pop", 1),
    no(2, "moto", "Universal"),
    no(70, "moto", "Antiga", 1, 2),
    no(8, "cilindrada", "160"),
    no(90, "cor", "Vermelho"),
];

describe("opcoesDeCategoria", () => {
    it("mostra o caminho inteiro, em ordem, e avisa quando está escondida", () => {
        expect(
            opcoesDeCategoria([
                { id: 2, title: "Biz 125", parent_id: 1, status_id: 1 },
                { id: 1, title: "Protetores", parent_id: null, status_id: 1 },
                { id: 3, title: "Cartelas", status_id: 2 },
                { id: 4, title: "Flores", parent_id: 3, status_id: 1 },
                { id: 5, title: "Órfã", parent_id: 99 },
            ])
        ).toEqual([
            { id: 3, rotulo: "Cartelas (escondida da loja)" },
            { id: 4, rotulo: "Cartelas › Flores (escondida da loja)" },
            { id: 5, rotulo: "Órfã" },
            { id: 1, rotulo: "Protetores" },
            { id: 2, rotulo: "Protetores › Biz 125" },
        ]);
    });
});

describe("árvore Tipo › Marca › Modelo", () => {
    beforeEach(() => vi.clearAllMocks());

    it("monta as escolhas só com nós ativos: marcas com modelos e detalhes com opção", () => {
        const escolhas = montarEscolhas(NOS);
        expect(escolhas.tipos.map((n) => n.title)).toEqual(["Protetores"]);
        expect(escolhas.marcas.map((m) => [m.marca.title, m.modelos.map((n) => n.title)])).toEqual([
            ["Honda", ["Biz", "Pop"]],
            ["Universal", []],
        ]);
        expect(escolhas.detalhes.map((d) => d.titulo)).toEqual(["Cilindrada"]);
    });

    it("marcar o modelo leva a marca; desmarcar a marca tira os modelos e preserva o resto", () => {
        const biz = NOS[2];
        const honda = NOS[1];
        const comBiz = alternarNo([90], biz, NOS);
        expect(comBiz).toEqual([90, 51, 1]);
        expect(alternarNo(comBiz, biz, NOS)).toEqual([90, 1]);
        expect(alternarNo([...comBiz, 61, 8], honda, NOS)).toEqual([90, 8]);
    });

    it("resume onde o cliente acha: com modelo, só os modelos; sem modelo, as marcas", () => {
        expect(resumoDasMotos([1, 51, 61, 2, 8], NOS)).toBe("Honda › Biz, Pop");
        expect(resumoDasMotos([1, 2], NOS)).toBe("Honda · Universal");
        expect(resumoDasMotos([90], NOS)).toBe("");
    });

    it("sem a rota da árvore devolve null, para a tela ficar só com a categoria", async () => {
        vi.mocked(api.get).mockRejectedValueOnce({ response: { status: 404 } });
        expect(await lerNos()).toBeNull();
        vi.mocked(api.get).mockResolvedValueOnce({ data: { data: NOS } });
        expect(await lerNos()).toEqual(NOS);
        expect(api.get).toHaveBeenCalledWith("categorias/nos");
    });

    it("lê e grava o conjunto completo de nós extras do produto", async () => {
        vi.mocked(api.get).mockResolvedValueOnce({ data: { categoria_id: 67, categoria_ids: [51, 1] } });
        expect(await lerExtras(6)).toEqual([51, 1]);
        expect(api.get).toHaveBeenCalledWith("produtos/6/categorias");
        await gravarExtras(6, [51, 1, 8]);
        expect(api.put).toHaveBeenCalledWith("produtos/6/categorias", { categoria_ids: [51, 1, 8] });
    });
});
