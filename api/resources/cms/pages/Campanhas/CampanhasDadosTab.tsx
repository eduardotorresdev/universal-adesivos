import { Button, Card, Select, TextArea, TextInput } from "@components";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm } from "react-hook-form";
import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "react-toastify";
import api from "@cms/api";
import { useHttp } from "@cms/hooks";
import {
    campanhaSchema,
    AlvoModo,
    CampanhaFormData,
    CanalCampanha,
} from "./campanhaForm";
import {
    AGENDAMENTOS,
    ALVOS,
    CANAIS,
    descreverAgendamento,
    descreverAlvo,
    descreverCanais,
    formatSegmentIds,
    isoParaDatetimeLocal,
    parseSegmentIds,
} from "./campanhaHelpers";
import "./Campanhas.sass";

interface CampanhasDadosTabProps {
    id?: string;
    onSaved?: () => void;
    // Campanha enviada (ou em envio) não muda mais (#102): a API devolve 409.
    somenteLeitura?: boolean;
    // Avisa quando há edição não salva: o envio manda a versão salva (#102).
    onEditadoChange?: (editado: boolean) => void;
}

type CupomOption = { id: number; codigo: string };

export const CampanhasDadosTab = ({ id, onSaved, somenteLeitura = false, onEditadoChange }: CampanhasDadosTabProps) => {
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);
    // O input de ids de segmento é texto livre ("1, 2, 3"); o array parseado
    // vai para o form via setValue.
    const [segmentosTexto, setSegmentosTexto] = useState("");

    const { data: cupons } = useHttp<CupomOption>({
        url: "cupons",
        method: "get",
    });

    const {
        register,
        handleSubmit,
        watch,
        setValue,
        reset,
        setError,
        formState: { errors, isDirty },
    } = useForm<CampanhaFormData>({
        resolver: yupResolver(campanhaSchema) as any,
        defaultValues: {
            titulo: "",
            corpo: "",
            canais: [],
            alvo_modo: "global",
            alvo_segmentos: [],
            agendamento_tipo: "pontual",
            agendado_para: "",
            cupom_id: null,
        },
    });

    const [
        titulo,
        canais,
        alvoModo,
        agendamentoTipo,
        agendadoPara,
        alvoSegmentos,
    ] = watch([
        "titulo",
        "canais",
        "alvo_modo",
        "agendamento_tipo",
        "agendado_para",
        "alvo_segmentos",
    ]);

    const canaisSelecionados: CanalCampanha[] = canais ?? [];

    const alternarCanal = (canal: CanalCampanha) => {
        const atual = canaisSelecionados;
        const proximo = atual.includes(canal)
            ? atual.filter((c) => c !== canal)
            : [...atual, canal];
        setValue("canais", proximo, { shouldValidate: !!errors.canais, shouldDirty: true });
    };

    // O input de ids é texto livre para o admin digitar confortavelmente
    // ("1, 2, 3"), mas a fonte da verdade é o campo RHF `alvo_segmentos`: cada
    // tecla espelha o array parseado no form (com validação), senão o yup valida
    // um `[]` obsoleto e o submit de "por segmento" nunca dispara.
    const alterarSegmentos = (texto: string) => {
        setSegmentosTexto(texto);
        setValue("alvo_segmentos", parseSegmentIds(texto), {
            shouldValidate: true,
            shouldDirty: true,
        });
    };

    const selecionarAlvo = (modo: AlvoModo) => {
        setValue("alvo_modo", modo, { shouldValidate: true, shouldDirty: true });
        // Sair do modo segmento zera os ids (campo + texto): global/fora não
        // dependem de segmento e o payload não deve carregar ids obsoletos.
        if (modo !== "segmento") {
            setSegmentosTexto("");
            setValue("alvo_segmentos", [], { shouldValidate: true, shouldDirty: true });
        }
    };

    useEffect(() => {
        let mounted = true;

        async function carregar() {
            if (!id) return;

            try {
                const response = await api.get(`campanhas/${id}`);
                const campanha = response.data;

                if (!mounted) return;

                reset({
                    titulo: campanha.titulo,
                    corpo: campanha.corpo,
                    imagem: campanha.imagem ?? "",
                    link_produto: campanha.link_produto ?? "",
                    link_promocao: campanha.link_promocao ?? "",
                    cupom_id: campanha.cupom_id ?? null,
                    canais: campanha.canais ?? [],
                    alvo_modo: campanha.alvo_modo,
                    alvo_segmentos: campanha.alvo_segmentos ?? [],
                    agendamento_tipo: campanha.agendamento_tipo,
                    agendado_para: isoParaDatetimeLocal(campanha.agendado_para),
                });
                setSegmentosTexto(formatSegmentIds(campanha.alvo_segmentos));
            } catch (e) {
                toast.error("Houve um problema ao carregar a campanha");
            }
        }

        carregar();

        return () => {
            mounted = false;
        };
    }, [id]);

    useEffect(() => {
        onEditadoChange?.(isDirty);
    }, [isDirty, onEditadoChange]);

    const onSubmit = async (data: CampanhaFormData) => {
        setLoading(true);

        // `alvo_segmentos` já é a fonte única da verdade (mantida em sincronia
        // pelo input via setValue e zerada ao sair do modo segmento), então o
        // payload é o próprio `data` validado — sem re-derivar de estado local.
        const payload = data;

        try {
            const response = id
                ? await api.put(`campanhas/${id}`, payload)
                : await api.post("campanhas", payload);

            toast.success(response.data.message);

            if (id) {
                reset(data); // o salvo vira a nova base: some o aviso de edição não salva
                onSaved?.();
            } else {
                navigate("/campanhas/listagem");
            }
        } catch (e: any) {
            const apiErrors = e.response?.data?.errors;

            if (e.response?.status === 422 && apiErrors) {
                Object.entries(apiErrors).forEach(([field, messages]) => {
                    setError(field as keyof CampanhaFormData, {
                        message: (messages as string[])[0],
                    });
                });
            } else {
                toast.error("Ocorreu um erro ao salvar a campanha");
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <Card
            span="full"
            subtitle={
                somenteLeitura
                    ? "Campanha enviada: o conteúdo fica registrado como foi e não pode mais ser editado."
                    : "Monte a campanha — a prévia ao lado resume canais, alvo e agendamento. Salve e use o envio abaixo."
            }
        >
            <div className="campanhas__layout">
                <form
                    className="form form--flex campanhas__form"
                    onSubmit={handleSubmit(onSubmit)}
                >
                    <fieldset className="campanhas__fieldset" disabled={somenteLeitura}>
                        {/* Conteúdo */}
                        <section className="campanhas__step">
                            <h4>Conteúdo</h4>

                            <TextInput
                                name="titulo"
                                label="Título"
                                placeholder="Ex.: Promoção de inverno"
                                register={register}
                                errorMessage={errors.titulo?.message}
                            />

                            <TextArea
                                name="corpo"
                                label="Mensagem"
                                placeholder="Escreva a mensagem que os clientes vão receber"
                                register={register}
                                errorMessage={errors.corpo?.message}
                            />

                            <TextInput
                                name="imagem"
                                label="Imagem (URL) — opcional"
                                placeholder="https://..."
                                register={register}
                                errorMessage={errors.imagem?.message}
                            />

                            <div className="campanhas__grid">
                                <TextInput
                                    name="link_produto"
                                    label="Link de produto — opcional"
                                    placeholder="https://..."
                                    register={register}
                                    errorMessage={errors.link_produto?.message}
                                />
                                <TextInput
                                    name="link_promocao"
                                    label="Link de promoção — opcional"
                                    placeholder="https://..."
                                    register={register}
                                    errorMessage={errors.link_promocao?.message}
                                />
                            </div>

                            <Select
                                name="cupom_id"
                                label="Cupom — opcional"
                                register={register}
                                errorMessage={errors.cupom_id?.message}
                            >
                                <option value="">Sem cupom</option>
                                {cupons.map((cupom) => (
                                    <option key={cupom.id} value={cupom.id}>
                                        {cupom.codigo}
                                    </option>
                                ))}
                            </Select>
                        </section>

                        {/* Canais */}
                        <section className="campanhas__step">
                            <h4>Canais</h4>
                            <div
                                className="campanhas__canais"
                                role="group"
                                aria-label="Canais de envio"
                            >
                                {CANAIS.map((canal) => (
                                    <button
                                        key={canal.valor}
                                        type="button"
                                        aria-pressed={canaisSelecionados.includes(
                                            canal.valor
                                        )}
                                        className={`campanhas__chip ${
                                            canaisSelecionados.includes(canal.valor)
                                                ? "campanhas__chip--active"
                                                : ""
                                        }`}
                                        onClick={() => alternarCanal(canal.valor)}
                                    >
                                        {canal.rotulo}
                                    </button>
                                ))}
                            </div>
                            {errors.canais && (
                                <span className="input__error">
                                    {errors.canais.message as string}
                                </span>
                            )}
                        </section>

                        {/* Alvo */}
                        <section className="campanhas__step">
                            <h4>Alvo</h4>
                            <div
                                className="campanhas__alvo"
                                role="radiogroup"
                                aria-label="Alvo da campanha"
                            >
                                {ALVOS.map((alvo) => (
                                    <button
                                        key={alvo.valor}
                                        type="button"
                                        role="radio"
                                        aria-checked={alvoModo === alvo.valor}
                                        className={`campanhas__chip ${
                                            alvoModo === alvo.valor
                                                ? "campanhas__chip--active"
                                                : ""
                                        }`}
                                        onClick={() => selecionarAlvo(alvo.valor)}
                                    >
                                        {alvo.rotulo}
                                    </button>
                                ))}
                            </div>

                            {alvoModo === "segmento" && (
                                <TextInput
                                    name="alvo_segmentos_texto"
                                    label="IDs de segmento"
                                    placeholder="Ex.: 1, 2, 3"
                                    helperText="Separe os ids por vírgula."
                                    value={segmentosTexto}
                                    onChange={(e) =>
                                        alterarSegmentos(e.target.value)
                                    }
                                    errorMessage={
                                        errors.alvo_segmentos?.message as string
                                    }
                                />
                            )}
                        </section>

                        {/* Agendamento */}
                        <section className="campanhas__step">
                            <h4>Agendamento</h4>
                            <div
                                className="campanhas__alvo"
                                role="radiogroup"
                                aria-label="Tipo de agendamento"
                            >
                                {AGENDAMENTOS.map((ag) => (
                                    <button
                                        key={ag.valor}
                                        type="button"
                                        role="radio"
                                        aria-checked={agendamentoTipo === ag.valor}
                                        className={`campanhas__chip ${
                                            agendamentoTipo === ag.valor
                                                ? "campanhas__chip--active"
                                                : ""
                                        }`}
                                        onClick={() =>
                                            setValue("agendamento_tipo", ag.valor, {
                                                shouldValidate: true,
                                                shouldDirty: true,
                                            })
                                        }
                                    >
                                        {ag.rotulo}
                                    </button>
                                ))}
                            </div>

                            {agendamentoTipo === "pontual" && (
                                <div className="input">
                                    <label
                                        htmlFor="agendado_para"
                                        className="input__label"
                                    >
                                        Enviar em — opcional
                                    </label>
                                    <div className="input__wrap">
                                        <input
                                            {...register("agendado_para")}
                                            id="agendado_para"
                                            type="datetime-local"
                                            className="input__field"
                                        />
                                    </div>
                                    {errors.agendado_para && (
                                        <span className="input__error">
                                            {errors.agendado_para.message}
                                        </span>
                                    )}
                                </div>
                            )}
                            {agendamentoTipo === "recorrente" && (
                                <p className="campanhas__nota">
                                    A configuração de cadência e janela da campanha
                                    recorrente é definida em uma etapa futura.
                                </p>
                            )}
                        </section>
                    </fieldset>

                    {!somenteLeitura && (
                        <div className="campanhas__form-acoes">
                            <Button
                                type="button"
                                style="secondary"
                                onClick={() => navigate("/campanhas/listagem")}
                            >
                                Cancelar
                            </Button>
                            <Button loading={loading}>
                                {id ? "Salvar alterações" : "Criar campanha"}
                            </Button>
                        </div>
                    )}
                </form>

                <aside className="campanhas__preview" aria-live="polite">
                    <span className="campanhas__preview-rotulo">Prévia</span>
                    <h3 className="campanhas__preview-titulo">
                        {titulo || "Título da campanha"}
                    </h3>
                    <dl className="campanhas__preview-lista">
                        <div>
                            <dt>Canais</dt>
                            <dd>{descreverCanais(canaisSelecionados)}</dd>
                        </div>
                        <div>
                            <dt>Alvo</dt>
                            <dd>
                                {descreverAlvo({
                                    alvo_modo: alvoModo,
                                    alvo_segmentos: alvoSegmentos,
                                })}
                            </dd>
                        </div>
                        <div>
                            <dt>Agendamento</dt>
                            <dd>
                                {descreverAgendamento({
                                    agendamento_tipo: agendamentoTipo,
                                    agendado_para: agendadoPara,
                                })}
                            </dd>
                        </div>
                    </dl>
                    {!somenteLeitura && <span className="campanhas__preview-status">Rascunho</span>}
                </aside>
            </div>
        </Card>
    );
};
