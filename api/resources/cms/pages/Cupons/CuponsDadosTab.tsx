import { Button, Card, Checkbox, TextInput } from "@components";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm } from "react-hook-form";
import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "react-toastify";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faMoneyBill1Wave,
    faPercent,
    faTicket,
    faTriangleExclamation,
} from "@fortawesome/free-solid-svg-icons";
import api from "@cms/api";
import { cupomSchema, CupomFormData, TipoCupom } from "./cupomForm";
import {
    dataBRParaISO,
    descreverCupomPreview,
    isoParaDataBR,
    mascaraDataBR,
    problemasPreview,
    sufixoValor,
    validadeNoPassado,
    valorParaForm,
} from "./cupomHelpers";
import "./Cupons.sass";

interface CuponsDadosTabProps {
    id?: string;
    onSaved?: () => void;
}

const TIPO_OPCOES: {
    valor: TipoCupom;
    titulo: string;
    descricao: string;
    icon: typeof faPercent;
}[] = [
    {
        valor: "percent",
        titulo: "Percentual",
        descricao: "Desconto em % sobre o pedido",
        icon: faPercent,
    },
    {
        valor: "fixed",
        titulo: "Valor fixo",
        descricao: "Desconto em R$ sobre o pedido",
        icon: faMoneyBill1Wave,
    },
];

export const CuponsDadosTab = ({ id, onSaved }: CuponsDadosTabProps) => {
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);

    const {
        register,
        handleSubmit,
        watch,
        setValue,
        reset,
        setError,
        clearErrors,
        formState: { errors },
    } = useForm<CupomFormData>({
        resolver: yupResolver(cupomSchema) as any,
        defaultValues: {
            codigo: "",
            tipo: "percent",
            valor: undefined,
            validade: "",
            ativo: true,
        },
    });

    const [codigo, tipo, valor, validade, valorMinimo, usosPorCliente, usosTotais, ativo] =
        watch([
            "codigo",
            "tipo",
            "valor",
            "validade",
            "valor_minimo",
            "usos_por_cliente",
            "usos_totais",
            "ativo",
        ]);
    const sufixo = sufixoValor(tipo);
    const problemas = problemasPreview({ codigo, tipo, valor });
    // Data no passado é aceita (cupom pode nascer expirado de propósito), mas
    // a prévia avisa em amarelo — warning, não erro.
    const expirado = validadeNoPassado(validade);

    useEffect(() => {
        let mounted = true;

        async function carregar() {
            if (!id) return;

            try {
                const response = await api.get(`cupons/${id}`);
                const cupom = response.data;

                if (!mounted) return;

                reset({
                    codigo: cupom.codigo,
                    tipo: cupom.tipo,
                    // O cast decimal serializa "10.00"; valorParaForm limpa os
                    // decimais desnecessários ("10", "12.5") ao popular o form.
                    valor: valorParaForm(cupom.valor) as number,
                    ativo: cupom.ativo,
                    validade: isoParaDataBR(cupom.validade),
                    valor_minimo: valorParaForm(cupom.valor_minimo) ?? null,
                    usos_por_cliente: cupom.usos_por_cliente,
                    usos_totais: cupom.usos_totais,
                });
            } catch (e) {
                toast.error("Houve um problema ao carregar o cupom");
            }
        }

        carregar();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: CupomFormData) => {
        setLoading(true);

        // No form a validade circula como dd/mm/aaaa; a API espera yyyy-MM-dd.
        const payload = {
            ...data,
            validade: data.validade ? dataBRParaISO(data.validade) : null,
        };

        try {
            const response = id
                ? await api.put(`cupons/${id}`, payload)
                : await api.post("cupons", payload);

            toast.success(response.data.message);

            // Na edição o admin permanece no detalhe (pode seguir ajustando ou
            // conferir as métricas); só a criação volta para a listagem.
            if (id) {
                onSaved?.();
            } else {
                navigate("/cupons/listagem");
            }
        } catch (e: any) {
            const apiErrors = e.response?.data?.errors;

            if (e.response?.status === 422 && apiErrors) {
                Object.entries(apiErrors).forEach(([field, messages]) => {
                    setError(field as keyof CupomFormData, {
                        message: (messages as string[])[0],
                    });
                });
            } else {
                toast.error("Ocorreu um erro ao salvar o cupom");
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <Card
            span="full"
            subtitle="Monte o cupom em três passos — a prévia ao lado mostra como ele vai funcionar no checkout."
        >
            <div className="cupons__layout">
                <form
                    className="form form--flex cupons__form"
                    onSubmit={handleSubmit(onSubmit)}
                >
                    {/* Passo 1 — identificação */}
                    <section className="cupons__step">
                        <div className="cupons__step-head">
                            <span className="cupons__step-num">1</span>
                            <div>
                                <h4>Identificação</h4>
                                <p>
                                    O código que o cliente digita no checkout.
                                </p>
                            </div>
                        </div>

                        <TextInput
                            name="codigo"
                            label="Código"
                            placeholder="Ex.: PRIMEIRACOMPRA10"
                            helperText="Só letras e números — espaços são removidos e tudo vira maiúsculo."
                            register={register}
                            errorMessage={errors.codigo?.message}
                        />
                    </section>

                    {/* Passo 2 — desconto */}
                    <section className="cupons__step">
                        <div className="cupons__step-head">
                            <span className="cupons__step-num">2</span>
                            <div>
                                <h4>Desconto</h4>
                                <p>Quanto o cupom abate do pedido.</p>
                            </div>
                        </div>

                        <div
                            className="cupons__tipo-seg"
                            role="radiogroup"
                            aria-label="Tipo de desconto"
                        >
                            {TIPO_OPCOES.map((opcao) => (
                                <button
                                    key={opcao.valor}
                                    type="button"
                                    role="radio"
                                    aria-checked={tipo === opcao.valor}
                                    className={`cupons__tipo-card ${
                                        tipo === opcao.valor
                                            ? "cupons__tipo-card--active"
                                            : ""
                                    }`}
                                    onClick={() => {
                                        setValue("tipo", opcao.valor, {
                                            shouldValidate: false,
                                        });
                                        clearErrors("valor");
                                    }}
                                >
                                    <FontAwesomeIcon icon={opcao.icon} />
                                    <strong>{opcao.titulo}</strong>
                                    <span>{opcao.descricao}</span>
                                </button>
                            ))}
                        </div>

                        <TextInput
                            name="valor"
                            type="number"
                            label={`Valor (${sufixo})`}
                            placeholder={tipo === "percent" ? "Ex.: 10" : "Ex.: 25,00"}
                            register={register}
                            errorMessage={errors.valor?.message}
                        />
                    </section>

                    {/* Passo 3 — regras de uso */}
                    <section className="cupons__step">
                        <div className="cupons__step-head">
                            <span className="cupons__step-num">3</span>
                            <div>
                                <h4>Regras de uso</h4>
                                <p>
                                    Validade, valor mínimo e limites de
                                    resgate. Tudo opcional.
                                </p>
                            </div>
                        </div>

                        <div className="cupons__config">
                            <TextInput
                                name="validade"
                                label="Validade"
                                placeholder="dd/mm/aaaa"
                                value={validade ?? ""}
                                onChange={(e) =>
                                    // shouldValidate: sem isso a mensagem de
                                    // erro fica obsoleta na tela mesmo após
                                    // digitar uma data válida.
                                    setValue(
                                        "validade",
                                        mascaraDataBR(e.target.value),
                                        { shouldValidate: !!errors.validade }
                                    )
                                }
                                helperText="Deixe em branco para não expirar"
                                errorMessage={errors.validade?.message}
                            />

                            <TextInput
                                name="valor_minimo"
                                type="number"
                                label="Valor mínimo do carrinho"
                                placeholder="Sem mínimo"
                                register={register}
                                errorMessage={errors.valor_minimo?.message}
                            />

                            <TextInput
                                name="usos_por_cliente"
                                type="number"
                                label="Limite por cliente"
                                placeholder="Ilimitado"
                                register={register}
                                errorMessage={errors.usos_por_cliente?.message}
                            />

                            <TextInput
                                name="usos_totais"
                                type="number"
                                label="Limite global"
                                placeholder="Ilimitado"
                                register={register}
                                errorMessage={errors.usos_totais?.message}
                            />
                        </div>

                        <div className="cupons__config-ativo">
                            <Checkbox
                                name="ativo"
                                register={register}
                                defaultChecked
                            >
                                Cupom ativo
                            </Checkbox>
                            <small>
                                Cupons inativos não são aceitos no checkout.
                            </small>
                        </div>
                    </section>

                    <div className="cupons__form-acoes">
                        <Button
                            type="button"
                            style="secondary"
                            onClick={() => navigate("/cupons/listagem")}
                        >
                            Cancelar
                        </Button>
                        <Button loading={loading}>
                            {id ? "Salvar alterações" : "Criar cupom"}
                        </Button>
                    </div>
                </form>

                {/* Prévia viva — reflete o form em tempo real; quando código
                    ou valor violam as regras, esmaece e alerta em vez de
                    fingir um cupom válido. */}
                <aside
                    className={`cupons__preview ${
                        problemas.length > 0 ? "cupons__preview--invalido" : ""
                    }`}
                    aria-live="polite"
                >
                    <span className="cupons__preview-rotulo">Prévia</span>
                    <span
                        className={`cupons__preview-codigo ${
                            codigo
                                ? ""
                                : "cupons__preview-codigo--vazio"
                        }`}
                    >
                        <FontAwesomeIcon icon={faTicket} />
                        {codigo
                            ? codigo.toUpperCase().replace(/\s+/g, "")
                            : "SEUCUPOM"}
                    </span>
                    <p className="cupons__preview-descricao">
                        {descreverCupomPreview({
                            tipo,
                            valor,
                            validade,
                            valor_minimo: valorMinimo,
                            usos_por_cliente: usosPorCliente,
                            usos_totais: usosTotais,
                        })}
                    </p>
                    {problemas.map((problema) => (
                        <p key={problema} className="cupons__preview-alerta">
                            <FontAwesomeIcon icon={faTriangleExclamation} />
                            {problema}
                        </p>
                    ))}
                    {expirado && (
                        <p className="cupons__preview-aviso">
                            <FontAwesomeIcon icon={faTriangleExclamation} />
                            Validade no passado — já expirado, não será aceito
                            no checkout.
                        </p>
                    )}
                    {!ativo && (
                        <p className="cupons__preview-inativo">
                            Cupom inativo — não será aceito no checkout.
                        </p>
                    )}
                </aside>
            </div>
        </Card>
    );
};
