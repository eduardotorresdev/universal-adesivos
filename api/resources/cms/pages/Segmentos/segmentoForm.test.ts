import { describe, expect, it } from "vitest";
import { segmentoSchema } from "./segmentoForm";

describe("segmentoSchema", () => {
    it("form_nome_obrigatorio", async () => {
        await expect(
            segmentoSchema.validate({ nome: "", ativo: true })
        ).rejects.toThrow("Informe o nome do segmento.");
    });

    it("form_nome_maximo_255", async () => {
        await expect(
            segmentoSchema.validate({
                nome: "a".repeat(256),
                ativo: true,
            })
        ).rejects.toThrow("O nome deve ter no máximo 255 caracteres.");
    });

    it("form_nome_repetido_e_valido_ja_que_identidade_e_o_id", async () => {
        await expect(
            segmentoSchema.validate({ nome: "VIP", ativo: true })
        ).resolves.toMatchObject({ nome: "VIP" });
    });

    it("form_ativo_default_true_quando_ausente", async () => {
        await expect(
            segmentoSchema.validate({ nome: "VIP" })
        ).resolves.toMatchObject({ ativo: true });
    });

    it("form_ativo_false_e_respeitado", async () => {
        await expect(
            segmentoSchema.validate({ nome: "VIP", ativo: false })
        ).resolves.toMatchObject({ ativo: false });
    });
});
