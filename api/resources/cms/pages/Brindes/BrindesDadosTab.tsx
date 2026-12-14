import { Button, Card, Checkbox, Select, TextInput } from "@components";
import { ProdutoAutocomplete } from "@cms/components/ProdutoPicker/ProdutoAutocomplete";
import { ProdutoOpcao } from "@cms/components/ProdutoPicker/produtoPicker";
import { useHttp } from "@cms/hooks";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm } from "react-hook-form";
import { useEffect, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { toast } from "react-toastify";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faBoxOpen,
    faCartShopping,
    faTags,
} from "@fortawesome/free-solid-svg-icons";
import api from "@cms/api";
import { brindeSchema, BrindeFormData, CondicaoTipo } from "./brindeForm";

type Categoria = { id: number; title: string };

interface BrindesDadosTabProps {
    id?: string;
}

const CONDICAO_OPCOES: {
    valor: CondicaoTipo;
    titulo: string;
    descricao: string;
    icon: typeof faBoxOpen;
}[] = [
    {
        valor: "valor_total",
        titulo: "Valor do carrinho",
        descricao: "Carrinho atinge um valor mínimo",
        icon: faCartShopping,
    },
    {
        valor: "valor_categoria",
        titulo: "Valor por categoria",
        descricao: "Itens de uma categoria atingem um valor",
        icon: faTags,
    },
    {
        valor: "produto_gatilho",
        titulo: "Produto gatilho",
        descricao: "Levar N unidades de um produto",
        icon: faBoxOpen,
    },
];

export const BrindesDadosTab = ({ id }: BrindesDadosTabProps) => {
    const location = useLocation();
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);
    const [produtoGatilho, setProdutoGatilho] = useState<ProdutoOpcao | null>(
        null
    );
    const [produtoBrinde, setProdutoBrinde] = useState<ProdutoOpcao | null>(
        null
    );
    const { data: categorias } = useHttp<Categoria>({
        url: "categorias/nos?grupo=tipo",
        method: "get",
    });

    const {
        register,
        handleSubmit,
        watch,
        setValue,
        reset,
        setError,
        clearErrors,
        formState: { errors },
    } = useForm<BrindeFormData>({
        resolver: yupResolver(brindeSchema) as any,
        defaultValues: {
            nome: "",
            condicao_tipo: "valor_total",
            condicao_valor: null,
            condicao_categoria_id: null,
            condicao_produto_id: null,
            condicao_quantidade: null,
            brinde_produto_id: null,
            brinde_quantidade: 1,
            publico: "ambos",
            limite_total: null,
            limite_por_cliente: null,
            limite_por_cliente_periodo: "sempre",
            prioridade: 0,
            ativo: true,
            validade: null,
            segmento_id: null,
        },
    });

    const condicaoTipo = watch("condicao_tipo");
    const condicaoCategoriaId = watch("condicao_categoria_id");
    const publico = watch("publico");
    const periodoLimite = watch("limite_por_cliente_periodo");
    const segmentoId = watch("segmento_id");
    const [segmentos, setSegmentos] = useState<{ id: number; nome: string }[]>([]);

    useEffect(() => {
        api.get("segmentos")
            .then((r) => setSegmentos(r.data?.data ?? r.data ?? []))
            .catch(() => {});
    }, []);

    useEffect(() => {
        let mounted = true;

        async function carregar() {
            if (!id) return;

            try {
                const response = await api.get(`brindes/${id}`);
                const brinde = response.data;

                if (!mounted) return;

                reset({
                    nome: brinde.nome,
                    condicao_tipo: brinde.condicao_tipo,
                    condicao_valor:
                        brinde.condicao_valor != null
                            ? Number(brinde.condicao_valor)
                            : null,
                    condicao_categoria_id: brinde.condicao_categoria_id,
                    condicao_produto_id: brinde.condicao_produto_id,
                    condicao_quantidade: brinde.condicao_quantidade,
                    brinde_produto_id: brinde.brinde_produto_id,
                    brinde_quantidade: brinde.brinde_quantidade ?? 1,
                    publico: brinde.publico,
                    limite_total: brinde.limite_total,
                    limite_por_cliente: brinde.limite_por_cliente,
                    limite_por_cliente_periodo: brinde.limite_por_cliente_periodo ?? "sempre",
                    prioridade: brinde.prioridade,
                    ativo: brinde.ativo,
                    // O cast `date` do model serializa como ISO datetime; o input
                    // nativo type=date só entende yyyy-MM-dd.
                    validade: brinde.validade
                        ? String(brinde.validade).slice(0, 10)
                        : null,
                    segmento_id: brinde.segmento_id ?? null,
                });
                setProdutoGatilho(brinde.produto_gatilho ?? null);
                setProdutoBrinde(brinde.produto_brinde ?? null);
            } catch (e) {
                toast.error("Houve um problema ao carregar o brinde");
            }
        }

        carregar();

        return () => {
            mounted = false;
        };
    }, [id]);

    // Ao trocar o tipo de condição, zera os campos do tipo anterior para não
    // enviar um gatilho órfão (mesma UX do prepareForValidation do Request).
    const trocarCondicaoTipo = (tipo: CondicaoTipo) => {
        setValue("condicao_tipo", tipo);
        clearErrors([
            "condicao_valor",
            "condicao_categoria_id",
            "condicao_produto_id",
            "condicao_quantidade",
        ]);

        if (tipo === "produto_gatilho") {
            setValue("condicao_valor", null);
            setValue("condicao_categoria_id", null);
        } else {
            setProdutoGatilho(null);
            setValue("condicao_produto_id", null);
            setValue("condicao_quantidade", null);
        }

        if (tipo !== "valor_categoria") {
            setValue("condicao_categoria_id", null);
        }
    };

    const onSubmit = async (data: BrindeFormData) => {
        // Segmento só vale para logado: fora disso, a API recusa (422).
        const payload = {
            ...data,
            segmento_id: data.publico === "logado" ? data.segmento_id : null,
        };
        setLoading(true);

        try {
            const response = id
                ? await api.put(`brindes/${id}`, payload)
                : await api.post("brindes", payload);

            toast.success(response.data.message);
            navigate("/brindes/listagem", { state: location.state });
        } catch (e: any) {
            const apiErrors = e.response?.data?.errors;

            if (e.response?.status === 422 && apiErrors) {
                Object.entries(apiErrors).forEach(([field, messages]) => {
                    setError(field as keyof BrindeFormData, {
                        message: (messages as string[])[0],
                    });
                });
            } else {
                toast.error("Ocorreu um erro ao salvar o brinde");
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <Card
            span="full"
            subtitle="Monte a regra de compre-e-ganhe em três passos."
        >
            <form
                className="form form--flex brindes__form"
                onSubmit={handleSubmit(onSubmit)}
            >
                <TextInput
                    name="nome"
                    label="Nome do brinde"
                    register={register}
                    placeholder="Ex.: Chaveiro grátis nas compras acima de R$ 250"
                    errorMessage={errors.nome?.message}
                />

                {/* Passo 1 — condição */}
                <section className="brindes__step">
                    <div className="brindes__step-head">
                        <span className="brindes__step-num">1</span>
                        <div>
                            <h4>Quando o carrinho…</h4>
                            <p>O que dispara o brinde no carrinho do cliente.</p>
                        </div>
                    </div>

                    <div
                        className="brindes__condicao-seg"
                        role="radiogroup"
                        aria-label="Tipo de condição"
                    >
                        {CONDICAO_OPCOES.map((opcao) => (
                            <button
                                key={opcao.valor}
                                type="button"
                                role="radio"
                                aria-checked={condicaoTipo === opcao.valor}
                                className={`brindes__condicao-card ${
                                    condicaoTipo === opcao.valor
                                        ? "brindes__condicao-card--active"
                                        : ""
                                }`}
                                onClick={() => trocarCondicaoTipo(opcao.valor)}
                            >
                                <FontAwesomeIcon icon={opcao.icon} />
                                <strong>{opcao.titulo}</strong>
                                <span>{opcao.descricao}</span>
                            </button>
                        ))}
                    </div>

                    {(condicaoTipo === "valor_total" ||
                        condicaoTipo === "valor_categoria") && (
                        <TextInput
                            name="condicao_valor"
                            type="number"
                            label="Valor mínimo (R$)"
                            register={register}
                            errorMessage={errors.condicao_valor?.message}
                        />
                    )}

                    {condicaoTipo === "valor_categoria" && (
                        <Select
                            name="condicao_categoria_id"
                            label="Categoria gatilho"
                            register={register}
                            // Controlado pelo valor do form: as categorias chegam
                            // por fetch async, então o reset() da edição roda antes
                            // das <option> existirem. Sem value controlado, o select
                            // nativo não reflete a categoria já salva.
                            value={condicaoCategoriaId ?? ""}
                            onChange={(e) =>
                                setValue(
                                    "condicao_categoria_id",
                                    e.currentTarget.value
                                        ? Number(e.currentTarget.value)
                                        : null,
                                    { shouldValidate: true }
                                )
                            }
                            errorMessage={errors.condicao_categoria_id?.message}
                        >
                            <option value="">Selecionar categoria</option>
                            {categorias.map((categoria) => (
                                <option key={categoria.id} value={categoria.id}>
                                    {categoria.title}
                                </option>
                            ))}
                        </Select>
                    )}

                    {condicaoTipo === "produto_gatilho" && (
                        <>
                            <ProdutoAutocomplete
                                label="Produto gatilho"
                                value={produtoGatilho}
                                errorMessage={errors.condicao_produto_id?.message}
                                onSelect={(produto) => {
                                    setProdutoGatilho(produto);
                                    setValue("condicao_produto_id", produto.id);
                                    clearErrors("condicao_produto_id");
                                }}
                                onClear={() => {
                                    setProdutoGatilho(null);
                                    setValue("condicao_produto_id", null);
                                }}
                            />
                            <TextInput
                                name="condicao_quantidade"
                                type="number"
                                label="Quantidade gatilho"
                                register={register}
                                helperText="Quantas unidades do produto o carrinho precisa ter."
                                errorMessage={
                                    errors.condicao_quantidade?.message
                                }
                            />
                        </>
                    )}
                </section>

                {/* Passo 2 — recompensa */}
                <section className="brindes__step">
                    <div className="brindes__step-head">
                        <span className="brindes__step-num">2</span>
                        <div>
                            <h4>…ganha este brinde</h4>
                            <p>O item adicionado ao carrinho como cortesia.</p>
                        </div>
                    </div>

                    <ProdutoAutocomplete
                        label="Produto do brinde"
                        value={produtoBrinde}
                        errorMessage={errors.brinde_produto_id?.message}
                        onSelect={(produto) => {
                            setProdutoBrinde(produto);
                            setValue("brinde_produto_id", produto.id);
                            clearErrors("brinde_produto_id");
                        }}
                        onClear={() => {
                            setProdutoBrinde(null);
                            setValue(
                                "brinde_produto_id",
                                null as unknown as number
                            );
                        }}
                    />
                    <p className="brindes__form-hint">
                        O brinde pode ser o próprio produto gatilho — a linha é
                        aditiva, o item ganho não substitui o comprado.
                    </p>
                    <TextInput
                        name="brinde_quantidade"
                        type="number"
                        label="Quantidade do brinde"
                        register={register}
                        errorMessage={errors.brinde_quantidade?.message}
                    />
                </section>

                {/* Passo 3 — regras */}
                <section className="brindes__step">
                    <div className="brindes__step-head">
                        <span className="brindes__step-num">3</span>
                        <div>
                            <h4>Regras</h4>
                            <p>Público, limites, validade e prioridade.</p>
                        </div>
                    </div>

                    <div className="brindes__regras">
                        <Select
                            name="publico"
                            label="Público"
                            register={register}
                            value={publico}
                            onChange={(e) =>
                                setValue(
                                    "publico",
                                    e.currentTarget
                                        .value as BrindeFormData["publico"]
                                )
                            }
                            errorMessage={errors.publico?.message}
                        >
                            <option value="ambos">Convidado e logado</option>
                            <option value="convidado">Só convidado</option>
                            <option value="logado">Só logado</option>
                        </Select>

                        {publico === "logado" && (
                            <Select
                                name="segmento_id"
                                label="Segmento"
                                register={register}
                                value={segmentoId ?? ""}
                                onChange={(e) =>
                                    setValue(
                                        "segmento_id",
                                        e.currentTarget.value
                                            ? Number(e.currentTarget.value)
                                            : null
                                    )
                                }
                                errorMessage={errors.segmento_id?.message}
                            >
                                <option value="">Todos os logados</option>
                                {segmentos.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.nome}
                                    </option>
                                ))}
                            </Select>
                        )}

                        {/* Limites independentes do público (ADR 0011 §6). */}
                        <TextInput
                            name="limite_por_cliente"
                            type="number"
                            label="Limite por cliente"
                            register={register}
                            helperText="Quantas vezes cada cliente (conta ou telefone do convidado) pode ganhar. Vazio = sem limite."
                            errorMessage={errors.limite_por_cliente?.message}
                        />
                        {/* Janela do limite por cliente (#154): a vida toda ou o mês corrente (Brasília). */}
                        <Select
                            name="limite_por_cliente_periodo"
                            label="Limite por cliente vale"
                            register={register}
                            value={periodoLimite}
                            onChange={(e) =>
                                setValue(
                                    "limite_por_cliente_periodo",
                                    e.currentTarget
                                        .value as BrindeFormData["limite_por_cliente_periodo"]
                                )
                            }
                            errorMessage={errors.limite_por_cliente_periodo?.message}
                        >
                            <option value="sempre">no total</option>
                            <option value="mes">por mês</option>
                        </Select>
                        <TextInput
                            name="limite_total"
                            type="number"
                            label="Limite geral da promoção (todos os clientes somados)"
                            register={register}
                            helperText="Total de brindes que a promoção distribui no total. Vazio = sem limite."
                            errorMessage={errors.limite_total?.message}
                        />

                        {/* Input nativo type=date: o TextInput compartilhado só
                            cobre text/password/number, e a validade precisa de
                            um date picker que já entrega yyyy-MM-dd. */}
                        <div className="input">
                            <label htmlFor="validade" className="input__label">
                                Validade
                            </label>
                            <div className="input__wrap">
                                <input
                                    {...register("validade")}
                                    id="validade"
                                    type="date"
                                    className="input__field"
                                />
                            </div>
                            <span className="input__helper">
                                Opcional — vale até o fim desse dia (horário de
                                Brasília).
                            </span>
                            {errors.validade?.message && (
                                <span className="input__error">
                                    {errors.validade.message}
                                </span>
                            )}
                        </div>

                        <TextInput
                            name="prioridade"
                            type="number"
                            label="Prioridade"
                            register={register}
                            helperText="Maior prioridade vence quando mais de um brinde é elegível."
                            errorMessage={errors.prioridade?.message}
                        />
                    </div>

                    <div className="brindes__config-ativo">
                        <Checkbox name="ativo" register={register} defaultChecked>
                            Brinde ativo
                        </Checkbox>
                        <small>Brindes inativos não disparam no carrinho.</small>
                    </div>
                </section>

                <div className="brindes__form-acoes">
                    <Button
                        type="button"
                        style="secondary"
                        onClick={() =>
                            navigate("/brindes/listagem", {
                                state: location.state,
                            })
                        }
                    >
                        Cancelar
                    </Button>
                    <Button loading={loading}>
                        {id ? "Salvar alterações" : "Criar brinde"}
                    </Button>
                </div>
            </form>
        </Card>
    );
};
