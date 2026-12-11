import { describe, expect, it } from "vitest";
import {
    CupomRow,
    dataBRParaISO,
    descreverCupomPreview,
    descreverLimite,
    descreverLimites,
    formatarData,
    formatarDescontoBRL,
    formatarPercentual,
    isoParaDataBR,
    mascaraDataBR,
    montarPayloadToggleAtivo,
    paraDataInput,
    preencherSerieDias,
    problemasPreview,
    sufixoValor,
    validadeNoPassado,
    valorParaForm,
} from "./cupomHelpers";

describe("problemasPreview", () => {
    it("aceita cupom válido (sem problemas)", () => {
        expect(
            problemasPreview({ codigo: "MOTO10", tipo: "percent", valor: 10 })
        ).toEqual([]);
    });

    it("não acusa nada com o form ainda vazio", () => {
        expect(
            problemasPreview({ codigo: "", tipo: "percent", valor: null })
        ).toEqual([]);
    });

    it("acusa código com símbolo mesmo após normalização", () => {
        expect(
            problemasPreview({ codigo: "MOTO10!", tipo: "percent", valor: 10 })
        ).toContain("O código deve conter apenas letras e números.");
    });

    it("ignora espaços e caixa baixa (normalizados no submit)", () => {
        expect(
            problemasPreview({ codigo: " moto 10 ", tipo: "percent", valor: 10 })
        ).toEqual([]);
    });

    it("acusa código acima de 32 caracteres", () => {
        expect(
            problemasPreview({
                codigo: "A".repeat(33),
                tipo: "percent",
                valor: 10,
            })
        ).toContain("O código deve ter no máximo 32 caracteres.");
    });

    it("acusa percentual acima de 100", () => {
        expect(
            problemasPreview({ codigo: "MOTO10", tipo: "percent", valor: 150 })
        ).toContain("Cupons percentuais aceitam de 1% a 100%.");
    });

    it("acusa percentual quebrado", () => {
        expect(
            problemasPreview({ codigo: "MOTO10", tipo: "percent", valor: 10.5 })
        ).toContain("Cupons percentuais aceitam apenas valor inteiro.");
    });

    it("aceita valor fixo acima de 100, mas não zero/negativo", () => {
        expect(
            problemasPreview({ codigo: "MOTO10", tipo: "fixed", valor: 150.5 })
        ).toEqual([]);
        expect(
            problemasPreview({ codigo: "MOTO10", tipo: "fixed", valor: 0 })
        ).toContain("O valor do cupom deve ser maior que zero.");
    });
});

const baseRow = (overrides: Partial<CupomRow> = {}): CupomRow => ({
    id: 1,
    codigo: "MOTO10",
    tipo: "percent",
    valor: 10,
    ativo: true,
    validade: null,
    valor_minimo: null,
    usos_por_cliente: null,
    usos_totais: null,
    ...overrides,
});

describe("sufixoValor", () => {
    it("sufixoValor_percent_retorna_%", () => {
        expect(sufixoValor("percent")).toBe("%");
    });

    it("sufixoValor_fixed_retorna_R$", () => {
        expect(sufixoValor("fixed")).toBe("R$");
    });
});

describe("descreverLimite", () => {
    it("descreverLimite_null_retorna_Ilimitado", () => {
        expect(descreverLimite(null)).toBe("Ilimitado");
    });

    it("descreverLimite_3_retorna_3", () => {
        expect(descreverLimite(3)).toBe("3");
    });
});

describe("montarPayloadToggleAtivo", () => {
    it("montarPayloadToggleAtivo_inverte_ativo_preservando_campos", () => {
        const payload = montarPayloadToggleAtivo(
            baseRow({ ativo: true, codigo: "X" })
        );

        expect(payload.ativo).toBe(false);
        expect(payload.codigo).toBe("X");
    });

    it("inverte de inativo para ativo", () => {
        expect(
            montarPayloadToggleAtivo(baseRow({ ativo: false })).ativo
        ).toBe(true);
    });

    // Regressão: `validade` chega da API como datetime ISO completo (cast
    // `date` do Eloquent) — reenviar isso cru no PUT é inconsistente com o
    // que o form de edição envia (yyyy-MM-dd) e o Laravel aceitaria os dois,
    // mas o payload deve ser sempre normalizado.
    it("normaliza validade para yyyy-MM-dd ao reenviar no toggle", () => {
        const payload = montarPayloadToggleAtivo(
            baseRow({ validade: "2026-12-31T00:00:00.000000Z" })
        );

        expect(payload.validade).toBe("2026-12-31");
    });

    it("mantem validade nula quando o cupom nao tem validade", () => {
        expect(montarPayloadToggleAtivo(baseRow({ validade: null })).validade).toBeNull();
    });
});

describe("paraDataInput", () => {
    it("corta datetime ISO completo para yyyy-MM-dd", () => {
        expect(paraDataInput("2026-12-31T00:00:00.000000Z")).toBe(
            "2026-12-31"
        );
    });

    it("retorna undefined quando nao ha validade", () => {
        expect(paraDataInput(null)).toBeUndefined();
    });
});

describe("formatarDescontoBRL", () => {
    it("formatarDescontoBRL_45_retorna_R$_45,00", () => {
        expect(formatarDescontoBRL(45)).toBe(
            (45).toLocaleString("pt-BR", { style: "currency", currency: "BRL" })
        );
    });

    it("trata null como zero", () => {
        expect(formatarDescontoBRL(null)).toBe(
            (0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" })
        );
    });
});

describe("descreverLimites", () => {
    it("sem_limites_retorna_Sem_limites", () => {
        expect(descreverLimites(null, null)).toBe("Sem limites");
    });

    it("ambos_limites_ficam_compactos", () => {
        expect(descreverLimites(2, 100)).toBe("2×/cliente · 100 total");
    });

    it("so_um_limite_mostra_so_ele", () => {
        expect(descreverLimites(null, 100)).toBe("100 total");
    });
});

describe("formatarPercentual", () => {
    it("corta_decimais_desnecessarios_do_cast_decimal", () => {
        expect(formatarPercentual("10.00")).toBe("10%");
    });

    it("mantem_decimal_relevante_em_pt_br", () => {
        expect(formatarPercentual(12.5)).toBe("12,5%");
    });
});

describe("datas BR", () => {
    it("isoParaDataBR_converte_datetime_completo", () => {
        expect(isoParaDataBR("2026-12-31T00:00:00.000000Z")).toBe(
            "31/12/2026"
        );
    });

    it("dataBRParaISO_converte_data_valida", () => {
        expect(dataBRParaISO("31/12/2026")).toBe("2026-12-31");
    });

    it("dataBRParaISO_rejeita_data_inexistente", () => {
        expect(dataBRParaISO("31/02/2026")).toBeNull();
    });

    it("mascaraDataBR_injeta_barras_conforme_digita", () => {
        expect(mascaraDataBR("31122026")).toBe("31/12/2026");
        expect(mascaraDataBR("3112")).toBe("31/12");
        expect(mascaraDataBR("31/12/20269")).toBe("31/12/2026");
    });
});

describe("descreverCupomPreview", () => {
    it("cupom_percent_completo", () => {
        expect(
            descreverCupomPreview({
                tipo: "percent",
                valor: "10",
                validade: "31/12/2026",
                valor_minimo: "50",
                usos_por_cliente: "2",
                usos_totais: "100",
            })
        ).toBe(
            `10% de desconto · válido até 31/12/2026 · pedido mínimo de ${formatarDescontoBRL(
                50
            )} · 2× por cliente · 100 usos no total`
        );
    });

    it("cupom_minimo_sem_regras", () => {
        expect(
            descreverCupomPreview({ tipo: "percent", valor: 10 })
        ).toBe("10% de desconto · sem validade · uso ilimitado");
    });

    it("sem_valor_pede_o_desconto", () => {
        expect(descreverCupomPreview({ tipo: "fixed" })).toContain(
            "defina o desconto"
        );
    });
});

describe("validadeNoPassado", () => {
    const hoje = new Date(2026, 6, 6); // 06/07/2026 (mês 0-based), data local

    it("acusa data passada", () => {
        expect(validadeNoPassado("01/01/2020", hoje)).toBe(true);
    });

    it("hoje ainda vale (expira ao fim do dia)", () => {
        expect(validadeNoPassado("06/07/2026", hoje)).toBe(false);
    });

    it("data futura nao acusa", () => {
        expect(validadeNoPassado("31/12/2026", hoje)).toBe(false);
    });

    it("vazio ou data invalida nao acusam (o erro de formato e do schema)", () => {
        expect(validadeNoPassado("", hoje)).toBe(false);
        expect(validadeNoPassado(null, hoje)).toBe(false);
        expect(validadeNoPassado("31/02/2020", hoje)).toBe(false);
    });
});

describe("valorParaForm", () => {
    it("corta decimais desnecessarios do cast decimal", () => {
        expect(valorParaForm("10.00")).toBe(10);
    });

    it("mantem decimal relevante", () => {
        expect(valorParaForm("12.50")).toBe(12.5);
    });

    it("vazio/null viram undefined", () => {
        expect(valorParaForm("")).toBeUndefined();
        expect(valorParaForm(null)).toBeUndefined();
    });
});

describe("preencherSerieDias", () => {
    const zero = (dia: string) => ({ dia, resgates: 0, desconto: 0 });
    const ponto = (dia: string, resgates: number) => ({
        dia,
        resgates,
        desconto: 0,
    });

    it("preenche dias vazios do periodo com zero", () => {
        const serie = preencherSerieDias(
            [ponto("2026-07-02", 3)],
            "2026-07-01",
            "2026-07-04",
            zero
        );

        expect(serie.map((p) => p.dia)).toEqual([
            "2026-07-01",
            "2026-07-02",
            "2026-07-03",
            "2026-07-04",
        ]);
        expect(serie.map((p) => p.resgates)).toEqual([0, 3, 0, 0]);
    });

    it("sem de/ate (preset tudo) usa o min/max da propria serie", () => {
        const serie = preencherSerieDias(
            [ponto("2026-07-03", 1), ponto("2026-07-01", 2)],
            null,
            null,
            zero
        );

        expect(serie.map((p) => p.dia)).toEqual([
            "2026-07-01",
            "2026-07-02",
            "2026-07-03",
        ]);
        expect(serie[1].resgates).toBe(0);
    });

    it("serie vazia sem intervalo volta vazia", () => {
        expect(preencherSerieDias([], null, null, zero)).toEqual([]);
    });

    it("intervalo gigante volta a serie intacta (guarda-corpo)", () => {
        const original = [ponto("2024-01-01", 1), ponto("2026-07-01", 1)];
        expect(
            preencherSerieDias(original, null, null, zero)
        ).toEqual(original);
    });
});

describe("formatarData", () => {
    it("formata data iso para pt-BR", () => {
        expect(formatarData("2026-07-06")).toBe("06/07/2026");
    });

    it("formata datetime ISO completo (cast date do Eloquent) para pt-BR", () => {
        expect(formatarData("2026-07-06T00:00:00.000000Z")).toBe("06/07/2026");
    });

    it("trata ausencia de data", () => {
        expect(formatarData(null)).toBe("—");
    });
});
