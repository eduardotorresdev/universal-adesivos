import { describe, expect, it } from "vitest";
import { recomendacaoSchema } from "./recomendacaoForm";

const base = {
    gatilho_tipo: "produto",
    gatilho_produto_id: 10,
    gatilho_categoria_id: null,
    produto_recomendado_id: 20,
    prioridade: 0,
    ativo: true,
};

describe("form_gatilho_produto_exige_produto_gatilho", () => {
    it("gatilho produto sem gatilho_produto_id falha", async () => {
        await expect(
            recomendacaoSchema.validate({
                ...base,
                gatilho_produto_id: null,
            })
        ).rejects.toThrow(
            "Informe o produto gatilho para este tipo de recomendação."
        );
    });

    it("gatilho global nao exige nenhum alvo", async () => {
        await expect(
            recomendacaoSchema.validate({
                ...base,
                gatilho_tipo: "global",
                gatilho_produto_id: null,
                gatilho_categoria_id: null,
            })
        ).resolves.toMatchObject({ gatilho_tipo: "global" });
    });

    it("gatilho categoria sem gatilho_categoria_id falha", async () => {
        await expect(
            recomendacaoSchema.validate({
                ...base,
                gatilho_tipo: "categoria",
                gatilho_produto_id: null,
                gatilho_categoria_id: null,
            })
        ).rejects.toThrow(
            "Informe a categoria gatilho para este tipo de recomendação."
        );
    });
});

describe("form_produto_recomendado_diferente_do_gatilho", () => {
    it("mesmo id em produto_recomendado_id e gatilho_produto_id falha", async () => {
        await expect(
            recomendacaoSchema.validate({
                ...base,
                gatilho_produto_id: 10,
                produto_recomendado_id: 10,
            })
        ).rejects.toThrow(
            "O produto recomendado não pode ser o mesmo produto gatilho."
        );
    });

    it("ids diferentes passam", async () => {
        await expect(recomendacaoSchema.validate(base)).resolves.toMatchObject(
            { produto_recomendado_id: 20 }
        );
    });

    it("regra global pode recomendar o mesmo id que seria do gatilho (D3/ADR)", async () => {
        await expect(
            recomendacaoSchema.validate({
                ...base,
                gatilho_tipo: "global",
                gatilho_produto_id: null,
                produto_recomendado_id: 10,
            })
        ).resolves.toBeTruthy();
    });
});
