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
    faArrowRight,
    faBoxOpen,
    faGlobe,
    faTags,
} from "@fortawesome/free-solid-svg-icons";
import api from "@cms/api";
import {
    GatilhoTipo,
    recomendacaoSchema,
    RecomendacaoFormData,
} from "./recomendacaoForm";

type Categoria = { id: number; title: string };

interface RecomendacoesDadosTabProps {
    id?: string;
}

const GATILHO_OPCOES: {
    valor: GatilhoTipo;
    titulo: string;
    descricao: string;
    icon: typeof faBoxOpen;
}[] = [
    {
        valor: "produto",
        titulo: "Produto",
        descricao: "Um produto específico no carrinho",
        icon: faBoxOpen,
    },
    {
        valor: "categoria",
        titulo: "Categoria",
        descricao: "Qualquer produto de uma categoria",
        icon: faTags,
    },
    {
        valor: "global",
        titulo: "Global",
        descricao: "Padrão para qualquer carrinho",
        icon: faGlobe,
    },
];

export const RecomendacoesDadosTab = ({ id }: RecomendacoesDadosTabProps) => {
    const location = useLocation();
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);
    const [produtoGatilho, setProdutoGatilho] = useState<ProdutoOpcao | null>(
        null
    );
    const [produtoRecomendado, setProdutoRecomendado] =
        useState<ProdutoOpcao | null>(null);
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
    } = useForm<RecomendacaoFormData>({
        resolver: yupResolver(recomendacaoSchema) as any,
        defaultValues: {
            gatilho_tipo: "produto",
            gatilho_produto_id: null,
            gatilho_categoria_id: null,
            produto_recomendado_id: null,
            prioridade: 0,
            ativo: true,
            publico: "ambos",
            validade: null,
            segmento_id: null,
        },
    });

    const gatilhoTipo = watch("gatilho_tipo");
    const gatilhoCategoriaId = watch("gatilho_categoria_id");
    const publico = watch("publico");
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
                const response = await api.get(`recomendacoes/${id}`);
                const recomendacao = response.data;

                if (!mounted) return;

                reset({
                    gatilho_tipo: recomendacao.gatilho_tipo,
                    gatilho_produto_id: recomendacao.gatilho_produto_id,
                    gatilho_categoria_id: recomendacao.gatilho_categoria_id,
                    produto_recomendado_id: recomendacao.produto_recomendado_id,
                    prioridade: recomendacao.prioridade,
                    ativo: recomendacao.ativo,
                    publico: recomendacao.publico ?? "ambos",
                    validade: recomendacao.validade
                        ? String(recomendacao.validade).slice(0, 10)
                        : null,
                    segmento_id: recomendacao.segmento_id ?? null,
                });
                setProdutoGatilho(recomendacao.produto_gatilho ?? null);
                setProdutoRecomendado(recomendacao.produto_recomendado ?? null);
            } catch (e) {
                toast.error("Houve um problema ao carregar a recomendação");
            }
        }

        carregar();

        return () => {
            mounted = false;
        };
    }, [id]);

    // Ao trocar o tipo de gatilho, zera os campos do tipo anterior pra não
    // enviar um gatilho_produto_id órfão junto de um gatilho de categoria.
    const trocarGatilhoTipo = (tipo: GatilhoTipo) => {
        setValue("gatilho_tipo", tipo);
        clearErrors(["gatilho_produto_id", "gatilho_categoria_id"]);

        if (tipo !== "produto") {
            setProdutoGatilho(null);
            setValue("gatilho_produto_id", null);
        }
        if (tipo !== "categoria") {
            setValue("gatilho_categoria_id", null);
        }
    };

    const onSubmit = async (data: RecomendacaoFormData) => {
        setLoading(true);
        // Segmento só vale para logado: fora disso, a API recusa (422).
        const payload = {
            ...data,
            segmento_id: data.publico === "logado" ? data.segmento_id : null,
        };

        try {
            const response = id
                ? await api.put(`recomendacoes/${id}`, payload)
                : await api.post("recomendacoes", payload);

            toast.success(response.data.message);
            navigate("/recomendacoes/listagem", { state: location.state });
        } catch (e: any) {
            const apiErrors = e.response?.data?.errors;

            if (e.response?.status === 422 && apiErrors) {
                Object.entries(apiErrors).forEach(([field, messages]) => {
                    setError(field as keyof RecomendacaoFormData, {
                        message: (messages as string[])[0],
                    });
                });
            } else {
                toast.error("Ocorreu um erro ao salvar a recomendação");
            }
        } finally {
            setLoading(false);
        }
    };

    const categoriaSelecionada = categorias.find(
        (c) => String(c.id) === String(gatilhoCategoriaId)
    );

    const gatilhoResumo =
        gatilhoTipo === "produto"
            ? produtoGatilho?.title
            : gatilhoTipo === "categoria"
              ? categoriaSelecionada?.title
              : "qualquer carrinho";

    return (
        <Card
            span="full"
            subtitle="Monte a regra de sugestão de compra em três passos."
        >

            <form
                className="form form--flex recomendacoes__form"
                onSubmit={handleSubmit(onSubmit)}
            >
                {/* Passo 1 — gatilho */}
                <section className="recomendacoes__step">
                    <div className="recomendacoes__step-head">
                        <span className="recomendacoes__step-num">1</span>
                        <div>
                            <h4>Quando o carrinho tiver…</h4>
                            <p>O que precisa estar no carrinho para a regra disparar.</p>
                        </div>
                    </div>

                    <div className="recomendacoes__gatilho-seg" role="radiogroup" aria-label="Tipo de gatilho">
                        {GATILHO_OPCOES.map((opcao) => (
                            <button
                                key={opcao.valor}
                                type="button"
                                role="radio"
                                aria-checked={gatilhoTipo === opcao.valor}
                                className={`recomendacoes__gatilho-card ${
                                    gatilhoTipo === opcao.valor
                                        ? "recomendacoes__gatilho-card--active"
                                        : ""
                                }`}
                                onClick={() => trocarGatilhoTipo(opcao.valor)}
                            >
                                <FontAwesomeIcon icon={opcao.icon} />
                                <strong>{opcao.titulo}</strong>
                                <span>{opcao.descricao}</span>
                            </button>
                        ))}
                    </div>

                    {gatilhoTipo === "produto" && (
                        <ProdutoAutocomplete
                            label="Produto gatilho"
                            value={produtoGatilho}
                            excluirId={produtoRecomendado?.id}
                            errorMessage={errors.gatilho_produto_id?.message}
                            onSelect={(produto) => {
                                setProdutoGatilho(produto);
                                setValue("gatilho_produto_id", produto.id);
                                clearErrors("gatilho_produto_id");
                            }}
                            onClear={() => {
                                setProdutoGatilho(null);
                                setValue("gatilho_produto_id", null);
                            }}
                        />
                    )}

                    {gatilhoTipo === "categoria" && (
                        <Select
                            name="gatilho_categoria_id"
                            label="Categoria gatilho"
                            register={register}
                            // Controlado pelo valor do form: as categorias chegam
                            // via fetch async, então o reset() da edição roda antes
                            // das <option> existirem. Sem value controlado, o select
                            // nativo (register) não reflete a categoria já salva.
                            value={gatilhoCategoriaId ?? ""}
                            onChange={(e) =>
                                setValue(
                                    "gatilho_categoria_id",
                                    e.currentTarget.value
                                        ? Number(e.currentTarget.value)
                                        : null,
                                    { shouldValidate: true }
                                )
                            }
                            errorMessage={errors.gatilho_categoria_id?.message}
                        >
                            <option value="">Selecionar categoria</option>
                            {categorias.map((categoria) => (
                                <option key={categoria.id} value={categoria.id}>
                                    {categoria.title}
                                </option>
                            ))}
                        </Select>
                    )}

                    {gatilhoTipo === "global" && (
                        <p className="recomendacoes__form-hint">
                            A regra global vale como sugestão padrão quando
                            nenhuma regra de produto ou categoria se aplica.
                        </p>
                    )}
                </section>

                {/* Passo 2 — produto recomendado */}
                <section className="recomendacoes__step">
                    <div className="recomendacoes__step-head">
                        <span className="recomendacoes__step-num">2</span>
                        <div>
                            <h4>…recomende este produto</h4>
                            <p>O item sugerido ao cliente no carrinho.</p>
                        </div>
                    </div>

                    <ProdutoAutocomplete
                        label="Produto recomendado"
                        value={produtoRecomendado}
                        excluirId={produtoGatilho?.id}
                        errorMessage={errors.produto_recomendado_id?.message}
                        onSelect={(produto) => {
                            setProdutoRecomendado(produto);
                            setValue("produto_recomendado_id", produto.id);
                            clearErrors("produto_recomendado_id");
                        }}
                        onClear={() => {
                            setProdutoRecomendado(null);
                            setValue(
                                "produto_recomendado_id",
                                null as unknown as number
                            );
                        }}
                    />
                </section>

                {/* Prévia da regra */}
                <div className="recomendacoes__preview">
                    <span className="recomendacoes__preview-rotulo">
                        Prévia:
                    </span>
                    <span
                        className={`recomendacoes__preview-parte ${
                            gatilhoResumo
                                ? ""
                                : "recomendacoes__preview-parte--vazio"
                        }`}
                    >
                        {gatilhoResumo ?? "escolha o gatilho"}
                    </span>
                    <FontAwesomeIcon
                        icon={faArrowRight}
                        className="recomendacoes__preview-seta"
                    />
                    <span
                        className={`recomendacoes__preview-parte ${
                            produtoRecomendado
                                ? "recomendacoes__preview-parte--destaque"
                                : "recomendacoes__preview-parte--vazio"
                        }`}
                    >
                        {produtoRecomendado?.title ?? "escolha o produto"}
                    </span>
                </div>

                {/* Passo 3 — configurações */}
                <section className="recomendacoes__step">
                    <div className="recomendacoes__step-head">
                        <span className="recomendacoes__step-num">3</span>
                        <div>
                            <h4>Configurações</h4>
                            <p>
                                Público, validade, prioridade e status da regra.
                            </p>
                        </div>
                    </div>

                    <div className="recomendacoes__config">
                        <Select
                            name="publico"
                            label="Público"
                            register={register}
                            value={publico}
                            onChange={(e) =>
                                setValue(
                                    "publico",
                                    e.currentTarget
                                        .value as RecomendacaoFormData["publico"]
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

                        {/* Input nativo type=date, como no brinde: o TextInput só cobre text/password/number. */}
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
                            helperText="Maior prioridade aparece primeiro quando mais de uma regra é elegível."
                            errorMessage={errors.prioridade?.message}
                        />

                        <div className="recomendacoes__config-ativo">
                            <Checkbox
                                name="ativo"
                                register={register}
                                defaultChecked
                            >
                                Regra ativa
                            </Checkbox>
                            <small>
                                Regras inativas não disparam no carrinho.
                            </small>
                        </div>
                    </div>
                </section>

                <div className="recomendacoes__form-acoes">
                    <Button
                        type="button"
                        style="secondary"
                        onClick={() =>
                            navigate("/recomendacoes/listagem", {
                                state: location.state,
                            })
                        }
                    >
                        Cancelar
                    </Button>
                    <Button loading={loading}>
                        {id ? "Salvar alterações" : "Criar recomendação"}
                    </Button>
                </div>
            </form>
        </Card>
    );
};
