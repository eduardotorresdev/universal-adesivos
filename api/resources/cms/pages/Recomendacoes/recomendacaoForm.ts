import * as yup from "yup";
import { PublicoTipo, vazioParaNull } from "../Brindes/brindeForm";

export type GatilhoTipo = "produto" | "categoria" | "global";

export type RecomendacaoFormData = {
    gatilho_tipo: GatilhoTipo;
    gatilho_produto_id: number | null;
    gatilho_categoria_id: number | null;
    produto_recomendado_id: number | null;
    prioridade: number;
    ativo: boolean;
    publico: PublicoTipo;
    validade: string | null;
    segmento_id: number | null;
};

// Espelha as rules de App\Http\Requests\Api\RecomendacaoRequest (ADR 0012).
export const recomendacaoSchema = yup.object({
    gatilho_tipo: yup
        .mixed<GatilhoTipo>()
        .oneOf(["produto", "categoria", "global"])
        .required()
        .label("Tipo de gatilho"),
    gatilho_produto_id: yup
        .number()
        .nullable()
        .when("gatilho_tipo", {
            is: "produto",
            then: yup
                .number()
                .required("Informe o produto gatilho para este tipo de recomendação.")
                .nullable(),
            otherwise: yup.number().nullable(),
        }),
    gatilho_categoria_id: yup
        .number()
        .nullable()
        .when("gatilho_tipo", {
            is: "categoria",
            then: yup
                .number()
                .required("Informe a categoria gatilho para este tipo de recomendação.")
                .nullable(),
            otherwise: yup.number().nullable(),
        }),
    produto_recomendado_id: yup
        .number()
        .required()
        .label("Produto recomendado")
        .notOneOf(
            [yup.ref("gatilho_produto_id")],
            "O produto recomendado não pode ser o mesmo produto gatilho."
        ),
    prioridade: yup.number().integer().min(0).default(0),
    ativo: yup.boolean().default(true),
    // Mesmos campos do brinde, mais o segmento (só para logado; #121).
    publico: yup
        .mixed<PublicoTipo>()
        .oneOf(["convidado", "logado", "ambos"])
        .default("ambos")
        .label("Público"),
    validade: yup.string().nullable().transform(vazioParaNull),
    segmento_id: yup.number().nullable().transform(vazioParaNull),
});
