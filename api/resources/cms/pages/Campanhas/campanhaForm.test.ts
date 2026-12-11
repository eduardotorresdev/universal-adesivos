import { describe, expect, it } from "vitest";
import { campanhaSchema } from "./campanhaForm";

const base = {
    titulo: "Promoção de inverno",
    corpo: "Aproveite os descontos",
    canais: ["whatsapp"],
    alvo_modo: "global",
    agendamento_tipo: "pontual",
};

describe("titulo", () => {
    it("titulo_vazio_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, titulo: "" })
        ).rejects.toThrow("Informe o título da campanha.");
    });

    it("titulo_acima_de_255_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, titulo: "a".repeat(256) })
        ).rejects.toThrow("no máximo 255");
    });
});

describe("corpo", () => {
    it("corpo_vazio_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, corpo: "" })
        ).rejects.toThrow("Escreva a mensagem da campanha.");
    });
});

describe("canais", () => {
    it("sem_canal_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, canais: [] })
        ).rejects.toThrow("ao menos um canal");
    });

    it("um_canal_e_aceito", async () => {
        await expect(
            campanhaSchema.validate({ ...base, canais: ["notificacoes"] })
        ).resolves.toMatchObject({ canais: ["notificacoes"] });
    });

    it("canal_invalido_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, canais: ["sms"] })
        ).rejects.toThrow();
    });
});

describe("alvo", () => {
    it("alvo_segmento_sem_ids_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({
                ...base,
                alvo_modo: "segmento",
                alvo_segmentos: [],
            })
        ).rejects.toThrow("ao menos um segmento");
    });

    it("alvo_segmento_sem_campo_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, alvo_modo: "segmento" })
        ).rejects.toThrow("ao menos um segmento");
    });

    it("alvo_segmento_com_ids_e_aceito", async () => {
        await expect(
            campanhaSchema.validate({
                ...base,
                alvo_modo: "segmento",
                alvo_segmentos: [1, 2],
            })
        ).resolves.toMatchObject({ alvo_segmentos: [1, 2] });
    });

    it("alvo_global_sem_ids_e_aceito", async () => {
        await expect(
            campanhaSchema.validate({ ...base, alvo_modo: "global" })
        ).resolves.toBeTruthy();
    });

    it("alvo_fora_de_segmento_sem_ids_e_aceito", async () => {
        await expect(
            campanhaSchema.validate({ ...base, alvo_modo: "fora_de_segmento" })
        ).resolves.toBeTruthy();
    });

    it("alvo_invalido_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, alvo_modo: "todos" })
        ).rejects.toThrow();
    });
});

describe("agendamento", () => {
    it("agendamento_tipo_invalido_e_rejeitado", async () => {
        await expect(
            campanhaSchema.validate({ ...base, agendamento_tipo: "quinzenal" })
        ).rejects.toThrow();
    });

    it("pontual_com_data_e_aceito", async () => {
        await expect(
            campanhaSchema.validate({
                ...base,
                agendamento_tipo: "pontual",
                agendado_para: "2026-08-01T09:00",
            })
        ).resolves.toMatchObject({ agendado_para: "2026-08-01T09:00" });
    });

    it("agendado_para_vazio_vira_null", async () => {
        const resultado = await campanhaSchema.validate({
            ...base,
            agendado_para: "",
        });
        expect(resultado.agendado_para).toBeNull();
    });
});

it("campanha_valida_completa_resolve", async () => {
    await expect(
        campanhaSchema.validate({
            titulo: "Campanha completa",
            corpo: "Mensagem",
            imagem: "https://exemplo.test/img.png",
            link_produto: "https://exemplo.test/p/1",
            canais: ["whatsapp", "notificacoes"],
            alvo_modo: "segmento",
            alvo_segmentos: [1, 2, 3],
            agendamento_tipo: "pontual",
            agendado_para: "2026-08-01T09:00",
        })
    ).resolves.toBeTruthy();
});
