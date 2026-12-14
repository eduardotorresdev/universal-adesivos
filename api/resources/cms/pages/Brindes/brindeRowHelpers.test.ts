import { describe, expect, it } from "vitest";
import {
    BrindeRow,
    descreverCondicao,
    descreverLimite,
    descreverPublico,
    montarPayloadPrioridade,
    montarPayloadToggleAtivo,
} from "./brindeRowHelpers";

const baseRow = (overrides: Partial<BrindeRow> = {}): BrindeRow => ({
    id: 1,
    nome: "Chaveiro grátis",
    condicao_tipo: "valor_total",
    condicao_valor: "250.00",
    condicao_categoria_id: null,
    condicao_produto_id: null,
    condicao_quantidade: null,
    categoria_gatilho: null,
    produto_gatilho: null,
    produto_brinde: { id: 20, title: "Chaveiro" },
    brinde_produto_id: 20,
    brinde_quantidade: 1,
    publico: "ambos",
    limite_total: null,
    limite_por_cliente: null,
    prioridade: 0,
    ativo: true,
    validade: null,
    ...overrides,
});

describe("descreverCondicao", () => {
    it("descreve valor_total com valor em reais", () => {
        expect(descreverCondicao(baseRow())).toBe("Carrinho ≥ R$ 250,00");
    });

    it("descreve valor_categoria com o nome da categoria", () => {
        expect(
            descreverCondicao(
                baseRow({
                    condicao_tipo: "valor_categoria",
                    condicao_valor: "100.00",
                    condicao_categoria_id: 5,
                    categoria_gatilho: { id: 5, title: "Motos" },
                })
            )
        ).toBe("Motos ≥ R$ 100,00");
    });

    it("descreve produto_gatilho com quantidade e produto", () => {
        expect(
            descreverCondicao(
                baseRow({
                    condicao_tipo: "produto_gatilho",
                    condicao_valor: null,
                    condicao_produto_id: 30,
                    condicao_quantidade: 3,
                    produto_gatilho: { id: 30, title: "Capacete" },
                })
            )
        ).toBe("Leve 3× Capacete");
    });

    it("cai para — quando a relação da condição não veio carregada", () => {
        expect(
            descreverCondicao(
                baseRow({
                    condicao_tipo: "valor_categoria",
                    condicao_categoria_id: 5,
                    categoria_gatilho: null,
                })
            )
        ).toBe("—");
    });
});

describe("descreverPublico", () => {
    it("rotula cada público em pt-BR", () => {
        expect(descreverPublico(baseRow({ publico: "convidado" }))).toBe(
            "Convidado"
        );
        expect(descreverPublico(baseRow({ publico: "logado" }))).toBe("Logado");
        expect(descreverPublico(baseRow({ publico: "ambos" }))).toBe(
            "Convidado e logado"
        );
    });
});

describe("descreverLimite", () => {
    it("limite por cliente vale para qualquer público", () => {
        expect(descreverLimite(baseRow({ publico: "convidado", limite_por_cliente: 1 }))).toBe("1 por cliente");
        expect(descreverLimite(baseRow({ publico: "logado", limite_por_cliente: 2 }))).toBe("2 por cliente");
    });

    it("limite geral mostra que é somado entre clientes", () => {
        expect(descreverLimite(baseRow({ publico: "logado", limite_total: 10 }))).toBe("10 no total (todos os clientes)");
    });

    it("limite por cliente por mês (#154)", () => {
        expect(descreverLimite(baseRow({ limite_por_cliente: 1, limite_por_cliente_periodo: "mes", limite_total: 50 }))).toBe(
            "1 por cliente por mês · 50 no total"
        );
    });

    it("os dois juntos", () => {
        expect(descreverLimite(baseRow({ limite_por_cliente: 1, limite_total: 10 }))).toBe("1 por cliente · 10 no total");
    });

    it("sem limite", () => {
        expect(descreverLimite(baseRow({ publico: "ambos" }))).toBe("Sem limite");
    });
});

describe("montarPayloadToggleAtivo", () => {
    it("inverte ativo mantendo o objeto completo do brinde", () => {
        const payload = montarPayloadToggleAtivo(baseRow({ ativo: true }));

        expect(payload.ativo).toBe(false);
        expect(payload.nome).toBe("Chaveiro grátis");
        expect(payload.condicao_tipo).toBe("valor_total");
        expect(payload.condicao_valor).toBe(250);
        expect(payload.brinde_produto_id).toBe(20);
        expect(payload.publico).toBe("ambos");
    });

    it("inverte de inativo para ativo", () => {
        expect(montarPayloadToggleAtivo(baseRow({ ativo: false })).ativo).toBe(
            true
        );
    });
});

describe("montarPayloadPrioridade", () => {
    it("aplica a nova prioridade preservando o resto do brinde", () => {
        const payload = montarPayloadPrioridade(
            baseRow({ prioridade: 0, ativo: true }),
            7
        );

        expect(payload.prioridade).toBe(7);
        expect(payload.ativo).toBe(true);
        expect(payload.brinde_produto_id).toBe(20);
        expect(payload.condicao_valor).toBe(250);
    });
});
