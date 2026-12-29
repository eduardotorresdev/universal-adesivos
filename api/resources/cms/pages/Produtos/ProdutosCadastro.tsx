import { Content, Uploader } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useHttp } from "@cms/hooks";
import { Button, Card, Select, TextArea, TextInput } from "@components";
import { useForm, useFieldArray, Controller } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";
import "./Produtos.sass";
import { Dispatch, SetStateAction, useEffect, useState } from "react";
import api from "@cms/api";
import { toast } from "react-toastify";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";
import MaskedInput from "react-text-mask";
import { createNumberMask } from "text-mask-addons";
import Swal from "sweetalert2";
import {
    alternarSegmentoId,
    extrairSegmentoIdsAtuais,
    extrairSegmentosHerdados,
    SegmentoOpcao,
} from "./produtoSegmentos";
import {
    camposParaGrupos,
    erroDasVariacoes,
    gruposParaCampos,
    VariacaoCampo,
} from "./produtoVariacoes";
import {
    avisoDeCodigo,
    camposParaVariantes,
    erroDasVariantes,
    VarianteCampo,
    variantesParaCampos,
} from "./produtoVariantes";
import {
    gravarExtras,
    lerExtras,
    lerNos,
    No,
    resumoDasMotos,
} from "./produtoCategorias";
import { OndeAparece } from "./OndeAparece";
import { caminho } from "../Categorias/arvore";
import { CoresEVersoes } from "./CoresEVersoes";
import { ProdutoPrevia } from "./ProdutoPrevia";
import { precoUnitario, textosDaUnidade } from "../../../ts/precoUnitario";

type QuantidadeTipo = {
    id: number;
    title: string;
    template?: string | null;
    template_plural?: string | null;
};

type ProdutoData = {
    fotos: { id: number; url: string | null }[];
    title: string;
    codigo: string;
    description: string;
    status_id: number | string;
    categoria_id: number;
    oculto_ios: boolean;
    quantidades: {
        title: string;
        quantidade_tipo_id: string;
        quantidade: number;
        prev_price: number | string;
        price: number | string;
    }[];
};

const EMBALAGENS = ["Embalagem principal", "Segunda embalagem (opcional)"];

const temTipo = (tipo: unknown) => !!tipo && String(tipo) !== "0";

const schema = yup.object().shape({
    title: yup
        .string()
        .trim()
        .required("Escreva o nome do produto.")
        .max(255, "O nome ficou comprido demais. Encurte um pouco."),
    codigo: yup
        .string()
        .nullable()
        .max(30, "O código pode ter no máximo 30 letras ou números."),
    fotos: yup
        .array()
        .test("tem-foto", "Coloque pelo menos uma foto do produto.", (fotos) =>
            (fotos ?? []).some((foto: any) => Number(foto?.id) > 0)
        ),
    categoria_id: yup
        .number()
        .test(
            "selected",
            "Escolha a categoria onde o produto aparece.",
            (value) => (value || 0) > 0
        ),
    // A embalagem principal é obrigatória; a segunda só é conferida se tiver "Vendido em".
    quantidades: yup.array().of(
        yup.object().shape({
            quantidade_tipo_id: yup
                .string()
                .test(
                    "tipo",
                    "Escolha como o produto é vendido.",
                    function (tipo) {
                        return (
                            !this.path.startsWith("quantidades[0]") ||
                            temTipo(tipo)
                        );
                    }
                ),
            quantidade: yup.string().when("quantidade_tipo_id", {
                is: temTipo,
                then: (campo) =>
                    campo
                        .required("Diga quantas unidades vêm (ex.: 10).")
                        .matches(
                        /^[1-9]\d*$/,
                        "Diga quantas unidades vêm, só com números (ex.: 10)."
                    ),
            }),
            price: yup.string().when("quantidade_tipo_id", {
                is: temTipo,
                then: (campo) =>
                    campo.test(
                        "preco",
                        "Diga o preço (ex.: 12,90).",
                        (preco) => /[1-9]/.test(preco ?? "")
                    ),
            }),
        })
    ),
});

const unwrapApiData = <T,>(payload: T | { data: T }) =>
    payload && typeof payload === "object" && "data" in payload
        ? payload.data
        : payload;

/** "1.234,56" (campo com máscara) → 1234.56; vazio → 0. */
const precoDoCampo = (valor: unknown) =>
    Number(String(valor ?? "").replace(/\./g, "").replace(",", ".")) || 0;

const formatarBRL = (valor: number) =>
    `R$ ${valor.toFixed(2).replace(".", ",").replace(/\B(?=(\d{3})+(?!\d))/g, ".")}`;

/** 15.9 (API) → "15,90" (campo com máscara); vazio continua vazio. */
const precoParaCampo = (valor: unknown) =>
    valor === null || valor === undefined || valor === ""
        ? ""
        : Number(valor).toFixed(2).replace(".", ",");

function currencyMask(rawValue: any) {
    let numberMask = createNumberMask({
        prefix: "",
        includeThousandsSeparator: true,
        allowDecimal: true,
        requireDecimal: true,
        allowLeadingZeroes: false,
        thousandsSeparatorSymbol: ".",
        decimalSymbol: ",",
    });
    let mask = numberMask(rawValue);

    let decimalsRegex = /\,([0-9]{1,2})/;
    let result = decimalsRegex.exec(rawValue);
    // In case there is only one decimal
    if (result && result[1].length < 2) {
        mask.push("0");
    } else if (!result) {
        mask.push("0");
        mask.push("0");
    }

    return mask;
}

export const ProdutosCadastro = () => {
    const { id } = useParams();
    const location = useLocation();
    const navigate = useNavigate();
    const { data: quantidadeTipos, loading: quantidadeTiposLoading } =
        useHttp<QuantidadeTipo>({
            url: "quantidade-tipos",
            method: "get",
        });
    const { data: segmentos, loading: segmentosLoading } =
        useHttp<SegmentoOpcao>({
            url: "segmentos",
            method: "get",
        });
    const {
        control,
        register,
        handleSubmit,
        reset,
        setValue,
        setError,
        clearErrors,
        watch,
        formState: { errors, isDirty },
    } = useForm<ProdutoData>({
        resolver: yupResolver(schema),
        // Erro aparece ao sair do campo e some assim que o valor fica certo.
        mode: "onTouched",
        defaultValues: {
            fotos: [{ id: 0, url: null }],
            status_id: "1",
            quantidades: [
                { title: "Pacote - Primário" },
                { title: "Pacote - Secundário" },
            ],
        },
    });
    const {
        fields: fotos,
        append,
        remove,
    } = useFieldArray({
        control,
        name: "fotos",
    });
    const { fields: quantidades } = useFieldArray({
        control,
        name: "quantidades",
    });
    const [loading, setLoading] = useState(false);
    const [carregando, setCarregando] = useState(!!id);
    const [falhouAoCarregar, setFalhouAoCarregar] = useState(false);
    // O que fica fora do react-hook-form (cores, grade antiga, quem vê) marca a tela como alterada por aqui.
    const [mexeu, setMexeu] = useState(false);
    const [tentouSalvar, setTentouSalvar] = useState(false);
    const alterando =
        <T,>(setter: Dispatch<SetStateAction<T>>) =>
        (valor: SetStateAction<T>) => {
            setMexeu(true);
            setter(valor);
        };

    // Grade antiga (#180, ADR 0019): só 3 linhas de texto.
    const [variacoes, setVariacoes] = useState<VariacaoCampo[]>(
        gruposParaCampos(null)
    );
    // Variantes (ADR 0022): versão + cor (nome e hex), até 5 cores.
    const [variantes, setVariantes] = useState<VarianteCampo[]>([]);
    // Quem vê (ADR 0015): sem grupo marcado, o produto é de todos.
    const [segmentoIds, setSegmentoIds] = useState<number[]>([]);
    const [segmentosHerdados, setSegmentosHerdados] = useState<Record<number, string>>({});
    const [soExclusivos, setSoExclusivos] = useState(false);
    // Onde aparece (ADR 0022, fase 3): `nos` fica null enquanto a API não tem a árvore, e aí vale só a categoria.
    const [nos, setNos] = useState<No[] | null>(null);
    const [extras, setExtras] = useState<number[]>([]);
    // Sem ler os extras do produto, gravar por cima apagaria os que existem: a seção fica travada.
    const [extrasOk, setExtrasOk] = useState(true);
    const recarregarNos = async () => setNos(await lerNos());

    // Com variantes a grade antiga fica escondida: não valida nem envia.
    const erroOpcoes =
        (variantes.length ? null : erroDasVariacoes(variacoes)) ??
        erroDasVariantes(variantes);
    const erroQuemVe =
        soExclusivos && segmentoIds.length === 0
            ? 'Marque pelo menos um grupo, ou escolha "Todos os clientes".'
            : null;

    // Código não é único: só avisa quem já usa (espera o usuário parar de digitar).
    const codigo = watch("codigo");
    const [avisoCodigo, setAvisoCodigo] = useState<string | null>(null);
    useEffect(() => {
        const valor = (codigo ?? "").trim();
        if (!valor) {
            setAvisoCodigo(null);
            return;
        }
        const timer = setTimeout(async () => {
            try {
                const response = await api.get(
                    `produtos/codigos/${encodeURIComponent(valor)}`,
                    { params: id ? { exceto: id } : {} }
                );
                setAvisoCodigo(avisoDeCodigo(response.data?.data ?? []));
            } catch (e: any) {
                setAvisoCodigo(null);
            }
        }, 400);
        return () => clearTimeout(timer);
    }, [codigo, id]);

    const carregar = async (estaMontado: () => boolean = () => true) => {
        if (!id) {
            const arvore = await lerNos();
            if (estaMontado()) setNos(arvore);
            return;
        }
        setCarregando(true);
        setFalhouAoCarregar(false);

        try {
            const [response, arvore, extrasLidos] = await Promise.all([
                api.get(`produtos/cadastros/${id}`),
                lerNos(),
                // Sem conseguir ler os extras a árvore fica desligada: gravar por cima apagaria os que existem.
                lerExtras(id).catch(() => null),
            ]);
            if (!estaMontado()) return;
            setNos(arvore);
            setExtrasOk(!!extrasLidos);
            setExtras(extrasLidos ?? []);
            const produto = unwrapApiData(response.data);
            const produtoQuantidades = (produto.quantidades ?? []).map(
                (quantidade: any, index: number) => ({
                    ...quantidade,
                    title: index === 0 ? "Pacote - Primário" : quantidade.title,
                    price: precoParaCampo(quantidade.price),
                    // Sem formatar, "15.90" voltava para a API como 1590.
                    prev_price: precoParaCampo(quantidade.prev_price),
                })
            );
            reset({
                fotos: [...(produto.fotos ?? []), { id: 0, url: null }],
                title: produto.title,
                codigo: produto.codigo ?? "",
                description: produto.description,
                // Texto: o radio do react-hook-form compara com o `value` do input.
                status_id: String(produto.status_id),
                oculto_ios: !!produto.oculto_ios,
                categoria_id: produto.categoria_id,
                quantidades: [
                    ...produtoQuantidades,
                    ...[
                        { title: "Pacote - Primário" },
                        { title: "Pacote - Secundário" },
                    ].slice(produtoQuantidades.length),
                ],
            });
            const grupos = extrairSegmentoIdsAtuais(produto);
            setSegmentoIds(grupos);
            setSegmentosHerdados(extrairSegmentosHerdados(produto));
            setSoExclusivos(grupos.length > 0);
            // Com variantes, `variacoes` é a cópia derivada ("Opção"): não vai para o editor antigo.
            setVariacoes(
                gruposParaCampos(
                    produto.variantes?.length ? null : produto.variacoes
                )
            );
            setVariantes(variantesParaCampos(produto.variantes));
            setMexeu(false);
        } catch (e: any) {
            console.log(e);
            if (estaMontado()) setFalhouAoCarregar(true);
        } finally {
            if (estaMontado()) setCarregando(false);
        }
    };

    useEffect(() => {
        let mounted = true;
        carregar(() => mounted);

        return () => {
            mounted = false;
        };
    }, [id]);

    // Fechar ou recarregar a aba com alterações pede confirmação do navegador.
    const alterado = (isDirty || mexeu) && !loading;
    useEffect(() => {
        if (!alterado) return;
        const avisar = (e: BeforeUnloadEvent) => {
            e.preventDefault();
            e.returnValue = "";
        };
        window.addEventListener("beforeunload", avisar);
        return () => window.removeEventListener("beforeunload", avisar);
    }, [alterado]);

    const voltarParaLista = () =>
        navigate("/produtos/listagem", { state: location.state });

    const cancelar = async () => {
        if (alterado) {
            const resposta = await Swal.fire({
                title: "Sair sem salvar?",
                text: "O que você mudou neste produto será perdido.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Sim, sair sem salvar",
                confirmButtonColor: "#e55353",
                cancelButtonText: "Continuar editando",
            });
            if (!resposta.isConfirmed) return;
        }
        voltarParaLista();
    };

    const irParaOPrimeiroErro = () =>
        // Depois do render, para o erro já estar na tela.
        setTimeout(() =>
            document
                .querySelector(".produtos__form [data-erro], .produtos__form .input__error, .produtos__erro")
                ?.scrollIntoView({ block: "center", behavior: "smooth" })
        );

    const onSubmit = async (data: ProdutoData) => {
        if (erroOpcoes || erroQuemVe) {
            irParaOPrimeiroErro();
            return;
        }

        setLoading(true);
        const grupos = soExclusivos ? segmentoIds : [];
        const corpo = {
            ...data,
            quantidades: data.quantidades.filter((quantidade) =>
                temTipo(quantidade.quantidade_tipo_id)
            ),
            fotos: data.fotos.filter((foto) => Number(foto.id) !== 0),
            codigo: (data.codigo ?? "").trim() || null,
            // Com variantes a grade antiga fica escondida: não valida nem envia.
            variacoes: variantes.length ? [] : camposParaGrupos(variacoes),
            variantes: camposParaVariantes(variantes),
        };
        // Exclusivo novo nasce inativo e só é ativado depois de receber os grupos:
        // assim ele nunca aparece para todos, nem se a segunda chamada falhar.
        const nasceInativo =
            !id && grupos.length > 0 && String(corpo.status_id) === "1";
        let produtoId: number | null = id ? Number(id) : null;

        try {
            try {
                if (id) await api.put(`produtos/${id}`, corpo);
                else {
                    const response = await api.post(
                        "produtos",
                        nasceInativo ? { ...corpo, status_id: 2 } : corpo
                    );
                    produtoId = response.data?.id ?? null;
                }
            } catch (e: any) {
                console.log(e);
                // Erros de campo da API (422) vão para o próprio campo; o que foi digitado continua na tela.
                const camposComErro = Object.entries(
                    (e.response?.data?.errors ?? {}) as Record<string, string[]>
                );
                camposComErro.forEach(([campo, mensagens]) =>
                    setError(campo as any, { message: mensagens[0] })
                );
                toast.error(
                    camposComErro.length
                        ? `Não deu para salvar: ${camposComErro[0][1][0]}`
                        : e.response?.data?.message ||
                              "Não deu para salvar o produto. Confira a internet e tente de novo; o que você digitou continua aqui."
                );
                irParaOPrimeiroErro();
                return;
            }

            // O produto já está salvo. Quem vê e onde aparece são chamadas à parte, que precisam do id.
            const gravaQuemVe = !!id || grupos.length > 0;
            const gravaOndeAparece = !!nos && extrasOk && (!!id || extras.length > 0);
            const falhas: string[] = [];
            const gravar = async (nome: string, chamada: () => Promise<any>) => {
                try {
                    if (!produtoId) throw new Error("produto sem id");
                    await chamada();
                } catch (e: any) {
                    console.log(e);
                    falhas.push(nome);
                }
            };
            if (gravaQuemVe)
                await gravar("quem vê", () =>
                    api.put(`produtos/${produtoId}/segmentos`, {
                        segmento_ids: grupos,
                    })
                );
            if (gravaOndeAparece)
                await gravar("marca, modelo e detalhes", () =>
                    gravarExtras(produtoId!, extras)
                );
            if (nasceInativo && !falhas.includes("quem vê"))
                await gravar("a situação (ficou Inativo)", () =>
                    api.put(`produtos/${produtoId}`, corpo)
                );

            if (falhas.length === 0) {
                toast.success("Produto salvo com sucesso");
                voltarParaLista();
                return;
            }
            toast.error(
                `O produto foi salvo, mas faltou gravar: ${falhas.join(", ")}.` +
                    (nasceInativo &&
                    (falhas.includes("quem vê") ||
                        falhas.includes("a situação (ficou Inativo)"))
                        ? " Ele ficou Inativo (fora da loja) para não aparecer para todos."
                        : "") +
                    " Confira e salve de novo.",
                { autoClose: false }
            );
            setMexeu(false);
            reset(undefined, { keepValues: true });
            // Fica (ou cai) na edição do produto para tentar de novo, sem criar outro.
            if (!id)
                produtoId
                    ? navigate(`/produtos/cadastro/${produtoId}`, {
                          state: location.state,
                      })
                    : voltarParaLista();
        } finally {
            setLoading(false);
        }
    };

    const valores = watch();
    const principal = nos?.find((no) => no.id === Number(valores.categoria_id));
    const embalagem = valores.quantidades?.[0];
    const tipoDaEmbalagem = quantidadeTipos.find(
        (tipo) => String(tipo.id) === String(embalagem?.quantidade_tipo_id)
    );
    const unidades = Number(embalagem?.quantidade) || 0;
    const embalagensPreco = (valores.quantidades ?? []).map((q) => {
        const tipo = quantidadeTipos.find((t) => String(t.id) === String(q.quantidade_tipo_id));
        return {
            price: precoDoCampo(q.price),
            quantidade: Number(q.quantidade) || 0,
            // Mesma regra do QuantidadeProduto::unidadeDoTemplate: tipos "com pares" contam pares.
            unidade: /\bpar(es)?\b/i.test(tipo?.template ?? "") ? "par" : "un",
        };
    });
    const temErro =
        Object.keys(errors).length > 0 || !!erroOpcoes || !!erroQuemVe;

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/produtos/listagem">
                    Produtos
                </BreadcrumbItem>
                <BreadcrumbItem>{id ? "Editar" : "Novo produto"}</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">{id ? "Editar produto" : "Novo produto"}</h2>

            {carregando && <p role="status">Carregando o produto...</p>}
            {falhouAoCarregar && (
                <div className="produtos__vazio" role="alert">
                    <p>
                        Não consegui abrir este produto. Confira a internet e
                        tente de novo.
                    </p>
                    <Button type="button" onClick={() => carregar()}>
                        Tentar de novo
                    </Button>
                </div>
            )}

            {!carregando && !falhouAoCarregar && (
                <form
                    className="produtos__form"
                    noValidate
                    onSubmit={(e) => {
                        setTentouSalvar(true);
                        handleSubmit(onSubmit, irParaOPrimeiroErro)(e);
                    }}
                >
                    <div className="produtos__secoes">
                        <Card
                            title="1. Dados do produto"
                        >
                            <div className="form__group">
                                <TextInput
                                    name="title"
                                    className="form__field--2"
                                    label="Nome do produto"
                                    placeholder="ex.: Cartela Honda Biz 125 Flores"
                                    register={register}
                                    errorMessage={errors.title?.message}
                                />
                                <TextInput
                                    name="codigo"
                                    label="Código (opcional)"
                                    placeholder="ex.: 1000"
                                    helperText="Sai no pedido."
                                    register={register}
                                    errorMessage={errors.codigo?.message}
                                />
                                {avisoCodigo && (
                                    <p
                                        className="produtos__dica produtos__dica--aviso form__field--100"
                                        role="status"
                                    >
                                        {avisoCodigo}
                                    </p>
                                )}
                                <TextArea
                                    name="description"
                                    className="form__field--100"
                                    label="Descrição (opcional)"
                                    register={register}
                                    errorMessage={errors.description?.message}
                                />
                            </div>
                            <span className="input__label">Fotos</span>
                            <p className="produtos__dica">
                                A primeira é a capa. JPG, PNG, WEBP ou AVIF até 5 MB.
                            </p>
                            <div className="produtos__fotos">
                                {fotos.map((field, index) => (
                                    <Uploader
                                        key={field.id}
                                        id={watch(`fotos.${index}.id`)}
                                        imageUrl={watch(`fotos.${index}.url`)}
                                        name={`fotos.${index}.id`}
                                        aspectRatio={50 / 45}
                                        maxWidth={250}
                                        setValue={(nome: any, valor: any) => {
                                            setValue(nome, valor, {
                                                shouldDirty: true,
                                            });
                                            clearErrors("fotos");
                                        }}
                                        onUpload={() =>
                                            append({ id: 0, url: null })
                                        }
                                        onUploaded={(foto) =>
                                            setValue(
                                                `fotos.${index}.url`,
                                                foto.url ?? null
                                            )
                                        }
                                        onRemove={() =>
                                            fotos.length > 1 && remove(index)
                                        }
                                        options={{
                                            width: 700,
                                            height: 630,
                                            thumb: {
                                                width: 300,
                                                height: 270,
                                            },
                                            namespace: "produtos",
                                            style: "fit",
                                        }}
                                    />
                                ))}
                            </div>
                            {errors.fotos && (
                                <p className="produtos__erro" role="alert" data-erro>
                                    {(errors.fotos as any).message}
                                </p>
                            )}
                        </Card>

                        <Card
                            title="2. Onde aparece"
                        >
                            <input type="hidden" {...register("categoria_id")} />
                            <OndeAparece
                                erro={errors.categoria_id?.message}
                                principalId={Number(valores.categoria_id) || 0}
                                setPrincipal={(categoriaId) =>
                                    setValue("categoria_id", categoriaId, {
                                        shouldDirty: true,
                                        shouldValidate: true,
                                    })
                                }
                                nos={nos}
                                extrasOk={extrasOk}
                                extras={extras}
                                setExtras={alterando(setExtras)}
                                recarregar={recarregarNos}
                                tentarDeNovo={() => carregar()}
                            />
                        </Card>

                        <Card
                            title="3. Cores e versões"
                            subtitle="Opcional."
                        >
                            <CoresEVersoes
                                variantes={variantes}
                                setVariantes={alterando(setVariantes)}
                                variacoes={variacoes}
                                setVariacoes={alterando(setVariacoes)}
                                erro={tentouSalvar ? erroOpcoes : null}
                            />
                        </Card>

                        <Card
                            title="4. Embalagem e preço"
                        >
                            {quantidades.map((field, index) => (
                                <fieldset
                                    className="produtos__embalagem"
                                    key={field.id}
                                >
                                    <legend>
                                        {EMBALAGENS[index] ??
                                            `Embalagem ${index + 1}`}
                                    </legend>
                                    <div className="form__group">
                                        <Select
                                            name={`quantidades.${index}.quantidade_tipo_id`}
                                            register={register}
                                            label="Vendido em"
                                            errorMessage={
                                                errors.quantidades?.[index]
                                                    ?.quantidade_tipo_id?.message
                                            }
                                        >
                                            <option value="0">
                                                {quantidadeTiposLoading
                                                    ? "Carregando..."
                                                    : index === 0
                                                    ? "Escolha"
                                                    : index === 1
                                                    ? "Não tem segunda embalagem"
                                                    : "Remover esta embalagem"}
                                            </option>
                                            {quantidadeTipos.map((tipo) => (
                                                <option
                                                    key={tipo.id}
                                                    value={tipo.id}
                                                >
                                                    {tipo.title}
                                                </option>
                                            ))}
                                        </Select>
                                        <TextInput
                                            name={`quantidades.${index}.quantidade`}
                                            register={register}
                                            label="Quantas unidades vêm"
                                            placeholder="ex.: 10"
                                            errorMessage={
                                                errors.quantidades?.[index]
                                                    ?.quantidade?.message
                                            }
                                        />
                                        <Controller
                                            control={control}
                                            name={`quantidades.${index}.price`}
                                            render={({ field }) => (
                                                <MaskedInput
                                                    mask={currencyMask}
                                                    {...field}
                                                    render={(ref, props) => (
                                                        <TextInput
                                                            ref={ref}
                                                            name={`quantidades_${index}_price`}
                                                            {...props}
                                                            label="Preço (R$)"
                                                            placeholder="ex.: 12,90"
                                                            errorMessage={
                                                                errors
                                                                    .quantidades?.[
                                                                    index
                                                                ]?.price?.message
                                                            }
                                                        />
                                                    )}
                                                />
                                            )}
                                        />
                                        <Controller
                                            control={control}
                                            name={`quantidades.${index}.prev_price`}
                                            render={({ field }) => (
                                                <MaskedInput
                                                    mask={currencyMask}
                                                    {...field}
                                                    render={(ref, props) => (
                                                        <TextInput
                                                            ref={ref}
                                                            name={`quantidades_${index}_prev_price`}
                                                            {...props}
                                                            label="Preço antigo (R$)"
                                                            helperText="Opcional. Aparece riscado."
                                                            errorMessage={
                                                                errors
                                                                    .quantidades?.[
                                                                    index
                                                                ]?.prev_price
                                                                    ?.message
                                                            }
                                                        />
                                                    )}
                                                />
                                            )}
                                        />
                                    </div>
                                    {(() => {
                                        // #156: o cliente vê o preço por unidade e a economia do pacote.
                                        const unidade = precoUnitario(embalagensPreco, index);
                                        return unidade ? (
                                            <p className="produtos__dica" data-testid={`embalagem-unitario-${index}`}>
                                                {formatarBRL(unidade.unitario)}
                                                {textosDaUnidade(unidade.unidade).barra}
                                                {unidade.economia
                                                    ? ` · economiza ${unidade.economia.pct}% (${formatarBRL(unidade.economia.porUnidade)}${textosDaUnidade(unidade.unidade).barra}) contra a menor embalagem do mesmo tipo de contagem`
                                                    : ""}
                                            </p>
                                        ) : null;
                                    })()}
                                </fieldset>
                            ))}
                        </Card>

                        <Card
                            title="5. Quem vê"
                        >
                            <div
                                className="produtos__escolhas"
                                role="radiogroup"
                                aria-label="Quem vê este produto"
                            >
                                <label className="produtos__escolha">
                                    <input
                                        type="radio"
                                        name="quem_ve"
                                        checked={!soExclusivos}
                                        // Herdado de categoria exclusiva: "todos" não abriria o produto (#115).
                                        disabled={
                                            Object.keys(segmentosHerdados)
                                                .length > 0
                                        }
                                        onChange={() =>
                                            alterando(setSoExclusivos)(false)
                                        }
                                    />
                                    <span>
                                        <strong>Todos os clientes</strong>
                                        {Object.keys(segmentosHerdados).length >
                                            0 && (
                                            <small>
                                                Continua exclusivo via categoria{" "}
                                                {[
                                                    ...new Set(
                                                        Object.values(
                                                            segmentosHerdados
                                                        )
                                                    ),
                                                ].join(", ")}
                                                .
                                            </small>
                                        )}
                                    </span>
                                </label>
                                <label className="produtos__escolha">
                                    <input
                                        type="radio"
                                        name="quem_ve"
                                        checked={soExclusivos}
                                        onChange={() =>
                                            alterando(setSoExclusivos)(true)
                                        }
                                    />
                                    <span>
                                        <strong>Só clientes exclusivos</strong>
                                        <small>
                                            Só os grupos que você marcar.
                                        </small>
                                    </span>
                                </label>
                            </div>
                            {soExclusivos && (
                                <>
                                    <span className="input__label">
                                        Grupos de clientes que veem
                                    </span>
                                    <div className="produtos__segmentos-lista">
                                        {segmentosLoading &&
                                            "Carregando os grupos..."}
                                        {!segmentosLoading &&
                                            segmentos.length === 0 && (
                                                <span>
                                                    Você ainda não tem grupos
                                                    de clientes exclusivos.{" "}
                                                    <Link to="/segmentos/cadastro">
                                                        Criar um grupo
                                                    </Link>
                                                </span>
                                            )}
                                        {!segmentosLoading &&
                                            segmentos.map((segmento) => (
                                                <label
                                                    key={segmento.id}
                                                    className="checkbox"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        className="checkbox__input"
                                                        checked={segmentoIds.includes(
                                                            segmento.id
                                                        )}
                                                        disabled={
                                                            segmento.id in
                                                            segmentosHerdados
                                                        }
                                                        onChange={() =>
                                                            alterando(
                                                                setSegmentoIds
                                                            )((atual) =>
                                                                alternarSegmentoId(
                                                                    atual,
                                                                    segmento.id
                                                                )
                                                            )
                                                        }
                                                    />
                                                    <span className="checkbox__text">
                                                        {segmento.nome}
                                                        {!segmento.ativo &&
                                                            " (grupo desligado: ninguém dele vê)"}
                                                        {segmento.id in
                                                            segmentosHerdados &&
                                                            ` (via categoria ${segmentosHerdados[segmento.id]}: desvincule pela categoria, no segmento)`}
                                                    </span>
                                                </label>
                                            ))}
                                    </div>
                                    {tentouSalvar && erroQuemVe && (
                                        <p
                                            className="produtos__erro"
                                            role="alert"
                                            data-erro
                                        >
                                            {erroQuemVe}
                                        </p>
                                    )}
                                </>
                            )}
                        </Card>

                        <Card
                            title="6. Situação"
                        >
                            <div
                                className="produtos__escolhas"
                                role="radiogroup"
                                aria-label="Situação do produto"
                            >
                                <label className="produtos__escolha">
                                    <input
                                        type="radio"
                                        value="1"
                                        {...register("status_id")}
                                    />
                                    <span>
                                        <strong>Ativo</strong>
                                        <small>Aparece na loja e no app.</small>
                                    </span>
                                </label>
                                <label className="produtos__escolha">
                                    <input
                                        type="radio"
                                        value="2"
                                        {...register("status_id")}
                                    />
                                    <span>
                                        <strong>Inativo</strong>
                                        <small>
                                            Fora da loja (rascunho ou esgotado).
                                        </small>
                                    </span>
                                </label>
                            </div>
                            <label className="checkbox">
                                <input
                                    type="checkbox"
                                    className="checkbox__input"
                                    {...register("oculto_ios")}
                                />
                                <span className="checkbox__text">
                                    Esconder no app do iPhone. No site e no
                                    Android continua aparecendo.
                                </span>
                            </label>
                        </Card>
                    </div>

                    <aside className="produtos__lateral">
                        <ProdutoPrevia
                            titulo={valores.title ?? ""}
                            codigo={(valores.codigo ?? "").trim()}
                            fotoUrl={
                                valores.fotos?.find((foto) => foto.url)?.url ??
                                null
                            }
                            ondeAparece={
                                [
                                    principal &&
                                        caminho(principal, nos ?? [])
                                            .map((no) => no.title)
                                            .join(" › "),
                                    resumoDasMotos(extras, nos ?? []),
                                ]
                                    .filter(Boolean)
                                    .join(" › ") || null
                            }
                            preco={String(embalagem?.price ?? "")}
                            precoAntigo={String(embalagem?.prev_price ?? "")}
                            embalagem={
                                tipoDaEmbalagem && unidades
                                    ? (
                                          (unidades > 1
                                              ? tipoDaEmbalagem.template_plural
                                              : tipoDaEmbalagem.template) ??
                                          tipoDaEmbalagem.title
                                      ).replace(/\{n\}|\b1\b/, String(unidades))
                                    : null
                            }
                            variantes={variantes}
                            grupos={
                                soExclusivos
                                    ? segmentos
                                          .filter((s) =>
                                              segmentoIds.includes(s.id)
                                          )
                                          .map((s) => s.nome)
                                    : []
                            }
                            inativo={String(valores.status_id) === "2"}
                        />
                    </aside>

                    <div className="produtos__barra">
                        {tentouSalvar && temErro && (
                            <span className="produtos__erro" role="alert">
                                Ainda não salvou: corrija o que está marcado em
                                vermelho.
                            </span>
                        )}
                        <Button
                            type="button"
                            style="default"
                            onClick={cancelar}
                        >
                            Cancelar
                        </Button>
                        <Button loading={loading}>Salvar produto</Button>
                    </div>
                </form>
            )}
        </Content>
    );
};
