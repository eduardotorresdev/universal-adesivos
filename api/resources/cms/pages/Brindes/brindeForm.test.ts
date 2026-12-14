import { describe, expect, it } from "vitest";
import { brindeSchema } from "./brindeForm";

const base = {
    nome: "Chaveiro grátis",
    condicao_tipo: "valor_total",
    condicao_valor: 250,
    condicao_categoria_id: null,
    condicao_produto_id: null,
    condicao_quantidade: null,
    brinde_produto_id: 20,
    brinde_quantidade: 1,
    publico: "ambos",
    limite_total: null,
    limite_por_cliente: null,
    prioridade: 0,
    ativo: true,
    validade: null,
};

describe("form_condicao_valor_obrigatorio_por_tipo", () => {
    it("valor_total sem condicao_valor falha", async () => {
        await expect(
            brindeSchema.validate({ ...base, condicao_valor: null })
        ).rejects.toThrow(
            "Informe o valor da condição para este tipo de brinde."
        );
    });

    it("valor_total com valor <= 0 falha", async () => {
        await expect(
            brindeSchema.validate({ ...base, condicao_valor: 0 })
        ).rejects.toThrow("O valor da condição deve ser maior que zero.");
    });

    it("valor_categoria sem categoria falha", async () => {
        await expect(
            brindeSchema.validate({
                ...base,
                condicao_tipo: "valor_categoria",
                condicao_valor: 100,
                condicao_categoria_id: null,
            })
        ).rejects.toThrow(
            "Informe a categoria gatilho para este tipo de brinde."
        );
    });
});

describe("form_produto_gatilho_exige_produto_e_quantidade", () => {
    it("produto_gatilho sem produto e sem quantidade acusa os dois campos", async () => {
        try {
            await brindeSchema.validate(
                {
                    ...base,
                    condicao_tipo: "produto_gatilho",
                    condicao_valor: null,
                    condicao_produto_id: null,
                    condicao_quantidade: null,
                },
                { abortEarly: false }
            );
            throw new Error("esperava rejeição do schema");
        } catch (err: any) {
            expect(err.errors).toContain(
                "Informe o produto gatilho para este tipo de brinde."
            );
            expect(err.errors).toContain(
                "Informe a quantidade gatilho para este tipo de brinde."
            );
        }
    });

    it("produto_gatilho com quantidade 0 falha (min 1)", async () => {
        await expect(
            brindeSchema.validate({
                ...base,
                condicao_tipo: "produto_gatilho",
                condicao_valor: null,
                condicao_produto_id: 30,
                condicao_quantidade: 0,
            })
        ).rejects.toThrow("A quantidade gatilho deve ser de pelo menos 1.");
    });
});

describe("form_recompensa", () => {
    it("sem brinde_produto_id falha", async () => {
        await expect(
            brindeSchema.validate({ ...base, brinde_produto_id: null })
        ).rejects.toThrow("Selecione o produto do brinde.");
    });

    it("brinde pode ser o próprio produto gatilho (linha aditiva, ADR §8)", async () => {
        await expect(
            brindeSchema.validate({
                ...base,
                condicao_tipo: "produto_gatilho",
                condicao_valor: null,
                condicao_produto_id: 30,
                condicao_quantidade: 2,
                brinde_produto_id: 30,
            })
        ).resolves.toMatchObject({ brinde_produto_id: 30 });
    });
});

describe("form_limites", () => {
    it("limite_por_cliente 0 falha", async () => {
        await expect(
            brindeSchema.validate({
                ...base,
                publico: "logado",
                limite_por_cliente: 0,
            })
        ).rejects.toThrow("O limite por cliente deve ser de pelo menos 1.");
    });

    it("período do limite por cliente: sempre por padrão, mes aceito, outro valor falha (#154)", async () => {
        expect((await brindeSchema.validate({ ...base })).limite_por_cliente_periodo).toBe("sempre");
        expect((await brindeSchema.validate({ ...base, limite_por_cliente: 1, limite_por_cliente_periodo: "mes" })).limite_por_cliente_periodo).toBe("mes");
        await expect(brindeSchema.validate({ ...base, limite_por_cliente_periodo: "ano" })).rejects.toThrow();
    });

    it("limite_total 0 falha", async () => {
        await expect(
            brindeSchema.validate({ ...base, limite_total: 0 })
        ).rejects.toThrow("O limite total deve ser de pelo menos 1.");
    });
});

describe("form_payloads_minimos_validos", () => {
    it("valor_total válido passa", async () => {
        await expect(brindeSchema.validate(base)).resolves.toMatchObject({
            condicao_tipo: "valor_total",
            condicao_valor: 250,
        });
    });

    it("valor_categoria válido passa", async () => {
        await expect(
            brindeSchema.validate({
                ...base,
                condicao_tipo: "valor_categoria",
                condicao_valor: 100,
                condicao_categoria_id: 5,
            })
        ).resolves.toMatchObject({ condicao_categoria_id: 5 });
    });

    it("produto_gatilho válido passa", async () => {
        await expect(
            brindeSchema.validate({
                ...base,
                condicao_tipo: "produto_gatilho",
                condicao_valor: null,
                condicao_produto_id: 30,
                condicao_quantidade: 3,
            })
        ).resolves.toMatchObject({
            condicao_produto_id: 30,
            condicao_quantidade: 3,
        });
    });
});
