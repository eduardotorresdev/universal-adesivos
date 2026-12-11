import * as yup from "yup";

export type SegmentoFormData = {
    nome: string;
    ativo: boolean;
};

// Espelha as rules de App\Http\Requests\Api\SegmentoRequest (ADR 0015): nome
// obrigatório (não único — a identidade do Segmento é o id) e ativo booleano
// com default true no cadastro.
export const segmentoSchema = yup.object({
    nome: yup
        .string()
        .required("Informe o nome do segmento.")
        .max(255, "O nome deve ter no máximo 255 caracteres.")
        .label("Nome"),
    ativo: yup.boolean().default(true),
});
