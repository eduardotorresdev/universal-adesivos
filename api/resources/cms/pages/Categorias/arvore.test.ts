import { describe, expect, it, vi } from "vitest";

vi.mock("@cms/api", () => ({ default: {} }));

import {
    anoDoTexto,
    avisoDeVinculo,
    caminho,
    destinosDeMover,
    corpoDoPost,
    corpoDoPut,
    filhosDe,
    idsDaBusca,
    NoAdmin,
    podeTerFilho,
    reordenar,
} from "./arvore";

const no = (id: number, extra: Partial<NoAdmin> = {}): NoAdmin => ({
    id, parent_id: null, grupo: "moto", title: `N${id}`, status_id: 1, ordem: 0, ...extra,
});

const NOS = [
    no(1, { title: "Yamaha", ordem: 2 }), no(2, { title: "Honda", ordem: 1 }),
    no(3, { parent_id: 2, title: "Biz" }), no(4, { grupo: "ano", title: "Até 2017" }),
    no(5, { grupo: "tipo", title: "Protetores" }), no(6, { grupo: "tipo", title: "Protetor de tanque", parent_id: 5 }),
];

describe("árvore", () => {
    it("filhos por grupo e pai, em ordem", () => {
        expect(filhosDe(NOS, "moto", null).map((n) => n.title)).toEqual(["Honda", "Yamaha"]);
        expect(filhosDe(NOS, "moto", 2).map((n) => n.title)).toEqual(["Biz"]);
        expect(filhosDe(NOS, "tipo", null).map((n) => n.title)).toEqual(["Protetores"]);
    });
    it("caminho da raiz até o nó", () => {
        expect(caminho(NOS[2], NOS).map((n) => n.title)).toEqual(["Honda", "Biz"]);
    });
    it("só cria filho até o limite de níveis do grupo", () => {
        expect(podeTerFilho(NOS[1], NOS)).toBe(true); // marca -> modelo
        expect(podeTerFilho(NOS[2], NOS)).toBe(false); // modelo
        expect(podeTerFilho(NOS[3], NOS)).toBe(false); // ano é plano
        expect(podeTerFilho(NOS[4], NOS)).toBe(true); // tipo -> subtipo
        expect(podeTerFilho(NOS[5], NOS)).toBe(false);
    });
    it("busca sem acento mantém os ancestrais", () => {
        expect([...idsDaBusca(NOS, "biz")!].sort()).toEqual([2, 3]);
        expect([...idsDaBusca(NOS, "ate")!]).toEqual([4]);
        expect(idsDaBusca(NOS, "  ")).toBeNull();
    });
});

describe("destinosDeMover", () => {
    it("subtipo vai para outro tipo ou para o 1º nível; tipo com filhos não se move", () => {
        const nos = [...NOS, no(7, { grupo: "tipo", title: "Capas" })];
        expect(destinosDeMover(nos[5], nos)).toEqual([{ id: null, rotulo: "1º nível (tipo principal)" }, { id: 7, rotulo: "Capas" }]);
        expect(destinosDeMover(nos[4], nos)).toEqual([]);
        expect(destinosDeMover(nos[6], nos)).toEqual([{ id: 5, rotulo: "Protetores" }]);
    });
    it("modelo vai para outra marca; marca e grupos planos não se movem", () => {
        expect(destinosDeMover(NOS[2], NOS)).toEqual([{ id: 1, rotulo: "Yamaha" }]);
        expect(destinosDeMover(NOS[1], NOS)).toEqual([]);
        expect(destinosDeMover(NOS[3], NOS)).toEqual([]);
    });
});

describe("anoDoTexto", () => {
    it("entende as formas comuns", () => {
        expect(anoDoTexto("2019")).toEqual({ ano_inicio: 2019, ano_fim: 2019 });
        expect(anoDoTexto("2022 a 2019")).toEqual({ ano_inicio: 2019, ano_fim: 2022 });
        expect(anoDoTexto("Até 2017")).toEqual({ ano_fim: 2017 });
        expect(anoDoTexto("2018 em diante")).toEqual({ ano_inicio: 2018 });
        expect(anoDoTexto("novo")).toBeNull();
    });
});

describe("reordenar", () => {
    it("troca vizinhos e renumera quando todos têm a mesma ordem", () => {
        const irmaos = [no(1, { title: "A" }), no(2, { title: "B" }), no(3, { title: "C" })];
        expect(reordenar(irmaos, 3, -1)).toEqual([{ id: 3, ordem: 1 }, { id: 2, ordem: 2 }]);
    });
    it("não faz nada nas pontas", () => {
        const irmaos = [no(1, { ordem: 0 }), no(2, { ordem: 1 })];
        expect(reordenar(irmaos, 1, -1)).toEqual([]);
        expect(reordenar(irmaos, 2, 1)).toEqual([]);
    });
});

describe("corpos", () => {
    it("PUT do ano reenvia os dois extremos; null limpa um", () => {
        const ano = no(1, { grupo: "ano", metadata: { ano_inicio: 2018, ano_fim: 2024 } });
        expect(corpoDoPut(ano, { title: "2018 a 2024" })).toMatchObject({ ano_inicio: 2018, ano_fim: 2024 });
        expect(corpoDoPut(ano, { ano_fim: null })).not.toHaveProperty("ano_fim");
    });
    it("PUT da cor mantém o hex", () => {
        expect(corpoDoPut(no(1, { grupo: "cor", metadata: { hex: "#aabbcc" } }), { status_id: 2 })).toMatchObject({ hex: "#aabbcc", status_id: 2 });
    });
    it("POST: marca, modelo, tipo, subtipo e ano", () => {
        const honda = no(9);
        expect(corpoDoPost("moto", { title: " Honda " })).toEqual({ grupo: "moto", papel: "marca", title: "Honda", status_id: 1 });
        expect(corpoDoPost("moto", { title: "Biz" }, honda)).toMatchObject({ papel: "modelo", parent_id: 9 });
        expect(corpoDoPost("tipo", { title: "Capas" })).toEqual({ grupo: "tipo", title: "Capas", status_id: 1 });
        expect(corpoDoPost("tipo", { title: "Capa de banco" }, { id: 5 })).toMatchObject({ parent_id: 5 });
        expect(corpoDoPost("ano", { title: "x", ano_inicio: "2018", ano_fim: "" })).toMatchObject({ ano_inicio: 2018 });
    });
});

describe("avisoDeVinculo", () => {
    const seg = { id: 1, nome: "Faixas" };
    it("conta os produtos e cita o estado de hoje", () => {
        const v = { produtos: 7, exclusivos: 7, motivo: "7 produtos, todos exclusivos de Revenda" };
        const aviso = avisoDeVinculo(no(1, { visibilidade: v }), seg);
        expect(aviso).toContain("7 produtos");
        expect(aviso).toContain("exclusivos de Faixas");
        expect(aviso).toContain("Hoje: 7 produtos, todos exclusivos de Revenda");
    });
    it("nó sem produtos avisa que os novos nascem exclusivos", () => {
        expect(avisoDeVinculo(no(1), seg)).toContain("já nascem exclusivos");
    });
});
