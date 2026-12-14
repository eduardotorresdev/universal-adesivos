import * as yup from "yup";

export type CondicaoTipo = "valor_total" | "valor_categoria" | "produto_gatilho";
export type PublicoTipo = "convidado" | "logado" | "ambos";

export type BrindeFormData = {
    nome: string;
    condicao_tipo: CondicaoTipo;
    condicao_valor: number | null;
    condicao_categoria_id: number | null;
    condicao_produto_id: number | null;
    condicao_quantidade: number | null;
    brinde_produto_id: number | null;
    brinde_quantidade: number;
    publico: PublicoTipo;
    limite_total: number | null;
    limite_por_cliente: number | null;
    limite_por_cliente_periodo: "sempre" | "mes";
    prioridade: number;
    ativo: boolean;
    validade: string | null;
    segmento_id: number | null;
};

// Campos numéricos vazios ("" do <input>, null do reset) viram null em vez de
// NaN — senão o yup vaza o typeError cru em inglês nos campos opcionais.
export const vazioParaNull = (valor: unknown, original: unknown) =>
    original === "" || original === null || Number.isNaN(original) ? null : valor;

// Espelha as rules de App\Http\Requests\Api\BrindeRequest (ADR 0011).
// As mensagens em pt-BR seguem as do BrindeRequest::messages() para o form e a
// API falarem a mesma língua ao usuário.
export const brindeSchema = yup.object({
    nome: yup
        .string()
        .required("Informe o nome do brinde.")
        .max(255, "O nome deve ter no máximo 255 caracteres.")
        .label("Nome"),
    condicao_tipo: yup
        .mixed<CondicaoTipo>()
        .oneOf(["valor_total", "valor_categoria", "produto_gatilho"])
        .required()
        .label("Tipo de condição"),
    condicao_valor: yup
        .number()
        .typeError("Informe o valor mínimo em números.")
        .nullable()
        .transform(vazioParaNull)
        .when("condicao_tipo", {
            is: (tipo: CondicaoTipo) =>
                tipo === "valor_total" || tipo === "valor_categoria",
            then: yup
                .number()
                .typeError("Informe o valor mínimo em números.")
                .nullable()
                .transform(vazioParaNull)
                .required("Informe o valor da condição para este tipo de brinde.")
                .moreThan(0, "O valor da condição deve ser maior que zero."),
            otherwise: yup.number().nullable().transform(vazioParaNull),
        }),
    condicao_categoria_id: yup
        .number()
        .nullable()
        .transform(vazioParaNull)
        .when("condicao_tipo", {
            is: "valor_categoria",
            then: yup
                .number()
                .nullable()
                .transform(vazioParaNull)
                .required(
                    "Informe a categoria gatilho para este tipo de brinde."
                ),
            otherwise: yup.number().nullable().transform(vazioParaNull),
        }),
    condicao_produto_id: yup
        .number()
        .nullable()
        .transform(vazioParaNull)
        .when("condicao_tipo", {
            is: "produto_gatilho",
            then: yup
                .number()
                .nullable()
                .transform(vazioParaNull)
                .required("Informe o produto gatilho para este tipo de brinde."),
            otherwise: yup.number().nullable().transform(vazioParaNull),
        }),
    condicao_quantidade: yup
        .number()
        .typeError("Informe a quantidade gatilho em números.")
        .nullable()
        .transform(vazioParaNull)
        .when("condicao_tipo", {
            is: "produto_gatilho",
            then: yup
                .number()
                .typeError("Informe a quantidade gatilho em números.")
                .nullable()
                .transform(vazioParaNull)
                .required(
                    "Informe a quantidade gatilho para este tipo de brinde."
                )
                .integer("A quantidade gatilho deve ser um número inteiro.")
                .min(1, "A quantidade gatilho deve ser de pelo menos 1."),
            otherwise: yup.number().nullable().transform(vazioParaNull),
        }),
    brinde_produto_id: yup
        .number()
        .typeError("Selecione o produto do brinde.")
        .required("Selecione o produto do brinde.")
        .label("Produto do brinde"),
    // Vazio volta ao default 1 (o BrindeRequest usa sometimes|min:1), evitando
    // um typeError quando o admin limpa o campo.
    brinde_quantidade: yup
        .number()
        .transform((valor, original) =>
            original === "" || original === null || Number.isNaN(original)
                ? 1
                : valor
        )
        .integer("A quantidade do brinde deve ser um número inteiro.")
        .min(1, "A quantidade do brinde deve ser de pelo menos 1.")
        .default(1),
    publico: yup
        .mixed<PublicoTipo>()
        .oneOf(["convidado", "logado", "ambos"])
        .required()
        .label("Público"),
    limite_total: yup
        .number()
        .typeError("Informe o limite total em números.")
        .nullable()
        .transform(vazioParaNull)
        .integer("O limite total deve ser um número inteiro.")
        .min(1, "O limite total deve ser de pelo menos 1."),
    limite_por_cliente: yup
        .number()
        .typeError("Informe o limite por cliente em números.")
        .nullable()
        .transform(vazioParaNull)
        .integer("O limite por cliente deve ser um número inteiro.")
        .min(1, "O limite por cliente deve ser de pelo menos 1."),
    limite_por_cliente_periodo: yup
        .mixed<"sempre" | "mes">()
        .oneOf(["sempre", "mes"])
        .default("sempre"),
    prioridade: yup.number().integer().min(0).default(0),
    ativo: yup.boolean().default(true),
    validade: yup.string().nullable().transform(vazioParaNull),
    // Só para logado (#122), como na recomendação.
    segmento_id: yup.number().nullable().transform(vazioParaNull),
});
