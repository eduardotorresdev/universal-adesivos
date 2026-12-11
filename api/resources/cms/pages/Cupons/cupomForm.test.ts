import { describe, expect, it } from "vitest";
import { cupomSchema } from "./cupomForm";

const base = {
    codigo: "MOTO10",
    tipo: "percent",
    valor: 10,
    ativo: true,
};

describe("codigo", () => {
    it("codigo_vazio_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, codigo: "" })
        ).rejects.toThrow();
    });

    it("codigo_normaliza_para_maiusculo_sem_espaco", async () => {
        await expect(
            cupomSchema.validate({ ...base, codigo: " mo to10 " })
        ).resolves.toMatchObject({ codigo: "MOTO10" });
    });

    it("codigo_com_caractere_invalido_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, codigo: "MOTO-10" })
        ).rejects.toThrow("apenas letras e números");
    });
});

describe("valor por tipo", () => {
    it("percent_valor_105_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, tipo: "percent", valor: 105 })
        ).rejects.toThrow("no máximo 100%");
    });

    it("percent_valor_fracionado_12_5_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, tipo: "percent", valor: 12.5 })
        ).rejects.toThrow("apenas valor inteiro");
    });

    it("fixed_valor_zero_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, tipo: "fixed", valor: 0 })
        ).rejects.toThrow("maior que zero");
    });

    it("fixed_valor_decimal_10_50_e_aceito", async () => {
        await expect(
            cupomSchema.validate({ ...base, tipo: "fixed", valor: 10.5 })
        ).resolves.toMatchObject({ valor: 10.5 });
    });

    // Regressão UX: valor vazio/não-numérico deve falhar com mensagem pt-BR,
    // não com o erro cru do yup ("must be a `number` type... NaN").
    it("valor_nao_numerico_gera_mensagem_pt_br", async () => {
        await expect(
            cupomSchema.validate({ ...base, valor: "abc" })
        ).rejects.toThrow("Informe o valor do desconto em números.");
    });
});

describe("validade", () => {
    it("validade_dd_mm_aaaa_e_aceita", async () => {
        await expect(
            cupomSchema.validate({ ...base, validade: "31/12/2026" })
        ).resolves.toMatchObject({ validade: "31/12/2026" });
    });

    it("validade_iso_e_rejeitada_no_form", async () => {
        await expect(
            cupomSchema.validate({ ...base, validade: "2026-12-31" })
        ).rejects.toThrow("dd/mm/aaaa");
    });

    it("validade_inexistente_31_02_e_rejeitada", async () => {
        await expect(
            cupomSchema.validate({ ...base, validade: "31/02/2026" })
        ).rejects.toThrow("dd/mm/aaaa");
    });

    it("validade_vazia_vira_undefined", async () => {
        const resultado = await cupomSchema.validate({
            ...base,
            validade: "",
        });

        expect(resultado.validade).toBeUndefined();
    });
});

describe("limites e valor minimo", () => {
    it("usos_por_cliente_zero_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, usos_por_cliente: 0 })
        ).rejects.toThrow();
    });

    it("usos_totais_vazio_vira_undefined", async () => {
        const resultado = await cupomSchema.validate({
            ...base,
            usos_totais: "",
        });

        expect(resultado.usos_totais).toBeUndefined();
    });

    it("valor_minimo_negativo_e_rejeitado", async () => {
        await expect(
            cupomSchema.validate({ ...base, valor_minimo: -1 })
        ).rejects.toThrow();
    });
});

it("cupom_percent_valido_completo_resolve", async () => {
    await expect(
        cupomSchema.validate({
            codigo: "VALIDO1",
            tipo: "percent",
            valor: 10,
            ativo: true,
            validade: "31/12/2026",
            valor_minimo: 50,
            usos_por_cliente: 2,
            usos_totais: 100,
        })
    ).resolves.toBeTruthy();
});
