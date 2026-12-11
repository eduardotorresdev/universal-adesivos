import * as yup from "yup";
import { dataBRParaISO } from "./cupomHelpers";

export type TipoCupom = "percent" | "fixed";

export type CupomFormData = {
    codigo: string;
    tipo: TipoCupom;
    valor: number;
    ativo: boolean;
    // No form a validade circula no formato dd/mm/aaaa (pt-BR); a conversão
    // para yyyy-MM-dd acontece só na montagem do payload (dataBRParaISO).
    validade?: string | null;
    valor_minimo?: number | null;
    usos_por_cliente?: number | null;
    usos_totais?: number | null;
};

const normalizarCodigo = (valor: unknown, original: unknown) =>
    typeof original === "string"
        ? original.toUpperCase().replace(/\s+/g, "")
        : valor;

const vazioParaUndefined = (valor: unknown, original: unknown) =>
    original === "" || original === null ? undefined : valor;

// Espelha as rules de App\Http\Requests\Api\CupomRequest.
// Todas as mensagens são explícitas em pt-BR — inclusive o typeError dos
// campos numéricos, senão o yup vaza o erro cru em inglês ("valor must be a
// `number` type... NaN") quando o campo fica vazio ou recebe texto.
export const cupomSchema = yup.object({
    codigo: yup
        .string()
        .transform(normalizarCodigo)
        .required("Informe o código do cupom.")
        .max(32, "O código deve ter no máximo 32 caracteres.")
        .matches(/^[A-Z0-9]+$/, "O código deve conter apenas letras e números.")
        .label("Código"),
    tipo: yup
        .mixed<TipoCupom>()
        .oneOf(["percent", "fixed"], "Escolha entre percentual e valor fixo.")
        .required("Escolha o tipo de desconto.")
        .label("Tipo"),
    valor: yup.number().when("tipo", {
        is: "percent",
        then: yup
            .number()
            .typeError("Informe o valor do desconto em números.")
            .required("Informe o valor do desconto.")
            .integer("Cupons percentuais aceitam apenas valor inteiro.")
            .min(1, "Cupons percentuais precisam de pelo menos 1%.")
            .max(100, "Cupons percentuais aceitam no máximo 100%."),
        otherwise: yup
            .number()
            .typeError("Informe o valor do desconto em números.")
            .required("Informe o valor do desconto.")
            .moreThan(0, "O valor do cupom deve ser maior que zero."),
    }),
    ativo: yup.boolean().default(true),
    validade: yup
        .string()
        .nullable()
        .transform(vazioParaUndefined)
        .test(
            "data-br",
            "Informe a validade no formato dd/mm/aaaa.",
            (valor) => valor == null || dataBRParaISO(valor) !== null
        ),
    valor_minimo: yup
        .number()
        .typeError("Informe o valor mínimo em números.")
        .nullable()
        .transform(vazioParaUndefined)
        .min(0, "O valor mínimo do carrinho não pode ser negativo."),
    usos_por_cliente: yup
        .number()
        .typeError("Informe o limite por cliente em números.")
        .nullable()
        .transform(vazioParaUndefined)
        .integer("O limite por cliente deve ser um número inteiro.")
        .min(1, "O limite por cliente deve ser de pelo menos 1 uso."),
    usos_totais: yup
        .number()
        .typeError("Informe o limite global em números.")
        .nullable()
        .transform(vazioParaUndefined)
        .integer("O limite global deve ser um número inteiro.")
        .min(1, "O limite global deve ser de pelo menos 1 uso."),
});
