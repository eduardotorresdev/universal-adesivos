import * as yup from "yup";

export type CanalCampanha = "whatsapp" | "notificacoes";
export type AlvoModo = "segmento" | "global" | "fora_de_segmento";
export type AgendamentoTipo = "pontual" | "recorrente";

export type CampanhaFormData = {
    titulo: string;
    corpo: string;
    imagem?: string | null;
    link_produto?: string | null;
    link_promocao?: string | null;
    cupom_id?: number | null;
    canais: CanalCampanha[];
    alvo_modo: AlvoModo;
    // Ids de Segmento — só exigidos no modo "segmento"; global/fora ignoram.
    alvo_segmentos?: number[];
    agendamento_tipo: AgendamentoTipo;
    // No form circula como "yyyy-MM-ddTHH:mm" (input datetime-local); a API
    // aceita esse formato e o Eloquent faz cast para datetime.
    agendado_para?: string | null;
};

const vazioParaNull = (valor: unknown, original: unknown) =>
    original === "" || original === null || original === undefined
        ? null
        : valor;

// Espelha App\Http\Requests\Api\CampanhaRequest. Rascunho apenas (#131) —
// sem regra de envio/dry-run (isso é #136). Mensagens explícitas em pt-BR.
export const campanhaSchema = yup.object({
    titulo: yup
        .string()
        .trim()
        .required("Informe o título da campanha.")
        .max(255, "O título deve ter no máximo 255 caracteres.")
        .label("Título"),
    corpo: yup
        .string()
        .trim()
        .required("Escreva a mensagem da campanha.")
        .label("Mensagem"),
    imagem: yup.string().nullable().transform(vazioParaNull),
    link_produto: yup.string().nullable().transform(vazioParaNull),
    link_promocao: yup.string().nullable().transform(vazioParaNull),
    cupom_id: yup
        .number()
        .nullable()
        .transform(vazioParaNull)
        .typeError("Selecione um cupom válido."),
    canais: yup
        .array()
        .of(
            yup
                .mixed<CanalCampanha>()
                .oneOf(["whatsapp", "notificacoes"], "Canal inválido.")
        )
        .min(1, "Escolha ao menos um canal de envio.")
        .required("Escolha ao menos um canal de envio."),
    alvo_modo: yup
        .mixed<AlvoModo>()
        .oneOf(
            ["segmento", "global", "fora_de_segmento"],
            "Escolha o alvo da campanha."
        )
        .required("Escolha o alvo da campanha.")
        .label("Alvo"),
    alvo_segmentos: yup
        .array()
        .of(yup.number())
        .when("alvo_modo", {
            is: "segmento",
            then: yup
                .array()
                .of(yup.number())
                .min(1, "Escolha ao menos um segmento para o alvo por segmento.")
                .required(
                    "Escolha ao menos um segmento para o alvo por segmento."
                ),
            otherwise: yup.array().of(yup.number()).nullable(),
        }),
    agendamento_tipo: yup
        .mixed<AgendamentoTipo>()
        .oneOf(["pontual", "recorrente"], "Escolha o tipo de agendamento.")
        .required("Escolha o tipo de agendamento.")
        .label("Agendamento"),
    agendado_para: yup.string().nullable().transform(vazioParaNull),
});
