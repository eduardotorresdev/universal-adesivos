import { describe, expect, it, vi } from "vitest";

vi.mock("@cms/api", () => ({ default: {} }));

import { avisoDeVinculo, corpoDoPost, corpoDoPut, montarArvore, NoAdmin, reordenar } from "./catalogo";

const no = (id: number, extra: Partial<NoAdmin> = {}): NoAdmin => ({
    id, parent_id: null, grupo: "moto", title: `N${id}`, status_id: 1, ordem: 0, ...extra,
});

describe("montarArvore", () => {
    it("aninha modelos na marca, ordena e separa os planos", () => {
        const arvore = montarArvore([
            no(1, { title: "Yamaha", ordem: 2 }), no(2, { title: "Honda", ordem: 1 }),
            no(3, { parent_id: 2, title: "Biz" }), no(4, { grupo: "ano" }), no(5, { grupo: "tipo", title: "Capas" }),
        ]);
        expect(arvore.marcas.map((m) => m.marca.title)).toEqual(["Honda", "Yamaha"]);
        expect(arvore.marcas[0].modelos.map((m) => m.title)).toEqual(["Biz"]);
        expect(arvore.planos.find((p) => p.grupo === "ano")!.nos).toHaveLength(1);
        expect(arvore.tipos.map((t) => t.title)).toEqual(["Capas"]);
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
    it("POST: marca, modelo e ano", () => {
        const honda = no(9);
        expect(corpoDoPost("moto", { title: " Honda " })).toEqual({ grupo: "moto", papel: "marca", title: "Honda", status_id: 1 });
        expect(corpoDoPost("moto", { title: "Biz" }, honda)).toMatchObject({ papel: "modelo", parent_id: 9 });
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
