import { Content } from "@cms/components";
import { Modal, ModalRef } from "@components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { ChangeEvent, ComponentType, FormEvent, useEffect, useRef, useState } from "react";
import api from "@cms/api";
import { toast } from "react-toastify";
import { useParams } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faBan, faPlus, faPrint } from "@fortawesome/free-solid-svg-icons";
import Swal from "sweetalert2";
import { Button, Select, TextInput } from "@components";
import Table from "@cms/components/Table/Table";
import { debounce } from "lodash";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm, Controller } from "react-hook-form";
import * as yup from "yup";
import { useHttp } from "@cms/hooks";
import ReactInputMaskLib from "react-input-mask";
const ReactInputMask = ReactInputMaskLib as ComponentType<any>;
import {
    PedidosStatusCarrossel,
    PedidosStatusCarrosselSkeleton,
} from "./PedidosStatusCarrossel";
import "./PedidosEdicao.sass";

type PedidoData = {
    usuario_id: string;
    usuario_nome: string;
    nome: string;
    telefone: string;
};

type Usuario = {
    id: number;
    nome: string;
};

const schema = yup
    .object({
        usuario_id: yup.number().nullable().label("Cliente"),
        nome: yup.string().nullable().label("Nome"),
        telefone: yup.string().nullable().label("Telefone"),
    })
    .required();

export const PedidosEdicao = () => {
    const { id } = useParams();
    const modalRef = useRef<ModalRef | null>(null);
    const tableRef = useRef<any>(null);
    const [pedido, setPedido] = useState<any>(null);
    const [loadingTotal, setLoadingTotal] = useState(false);
    const [loadingPdf, setLoadingPdf] = useState(false);
    const [cancelando, setCancelando] = useState(false);
    const { data: usuarios, loading: usuariosLoading } = useHttp<Usuario>({
        url: "usuarios",
        method: "get",
    });
    const [loading, setLoading] = useState(false);
    const {
        register,
        handleSubmit,
        control,
        reset,
        formState: { errors },
    } = useForm<PedidoData>({
        resolver: yupResolver(schema),
    });

    useEffect(() => {
        let mounted = true;

        async function getPedido() {
            if (!id) return;

            try {
                const response = await api.get(`pedidos/${id}`);

                if (mounted) {
                    setPedido(response.data);
                    reset(response.data);
                }
            } catch (e) {
                console.log(e);
                toast.error("Houve um problema ao carregar o pedido");
            }
        }
        getPedido();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: PedidoData) => {
        setLoading(true);

        try {
            await api.put(`pedidos/${id}`, data);
            toast.success("Pedido atualizado com sucesso");
        } catch (e) {
            toast.error("Ocorreu um erro ao salvar o pedido");
            console.log(e);
        } finally {
            setLoading(false);
        }
    };

    const gerarPdf = async () => {
        setLoadingPdf(true);
        try {
            const response = await api.get(`pedidos/${id}/pdf`, {
                responseType: "blob",
            });
            const a = document.createElement("a");
            a.href = URL.createObjectURL(response.data);
            a.target = "_blank";
            a.click();
            a.remove();
        } catch (e) {
            console.log(e);
        } finally {
            setLoadingPdf(false);
        }
    };

    const updateQuantidade = debounce(
        async (e: ChangeEvent<HTMLInputElement>, produto: any) => {
            const element = e.target;
            const quantidade = parseInt(element.value);

            if (isNaN(quantidade) || quantidade < 1) return;

            const price = produto.quantidades?.price ?? 0;
            try {
                await updateTotal(
                    price * quantidade - price * produto.quantidade
                );
                produto.quantidade = quantidade;
                await api.patch(`pedidos/produtos/${produto.id}`, {
                    quantidade: element.value,
                });
                toast.success("Quantidade atualizada com sucesso");
            } catch (e) {
                console.log(e);
                await updateTotal(
                    price * produto.quantidade - price * quantidade
                );
                toast.error("Ocorreu um erro ao atualizar a quantidade");
            }
        },
        500
    );

    const updateTotal = async (valor: number) => {
        setPedido((pedido: any) => ({
            ...pedido,
            valor: pedido.valor + valor,
        }));
    };

    const adicionarProduto = async (
        e: FormEvent<HTMLFormElement>,
        produto_id: number
    ) => {
        e.preventDefault();

        const form = e.target as HTMLFormElement;
        const button = form.querySelector("button");
        const data = new FormData(form);
        data.append("produto_id", produto_id.toString());
        data.append("quantidade", data.get(`quantidade[${produto_id}]`) || "");
        data.append(
            "quantidade_produto_id",
            data.get(`quantidade_produto_id[${produto_id}]`) || ""
        );

        button?.classList.toggle("button--disabled");
        try {
            const response = await api.post(`pedidos/${id}/produtos`, data);
            tableRef.current.update();
            const produto = response.data.produto;
            updateTotal(produto.quantidade * produto.quantidades.price);
            toast.success("Produto adicionado com sucesso");
        } catch (e) {
            console.log(e);
            toast.error("Ocorreu um erro ao adicionar o produto");
        } finally {
            button?.classList.toggle("button--disabled");
        }
    };

    const cancelarPedido = async () => {
        const result = await Swal.fire({
            title: "Cancelar este pedido?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, cancelar pedido",
            cancelButtonText: "Não",
            cancelButtonColor: "#aaa",
        });
        if (!result.isConfirmed) return;

        setCancelando(true);
        try {
            const response = await api.post(`pedidos/${id}/transicoes`, {
                status: "cancelado",
            });
            setPedido(response.data);
            toast.success("Status do pedido atualizado com sucesso");
        } catch (e) {
            console.log(e);
            toast.error("Ocorreu um erro ao atualizar o status do pedido");
        } finally {
            setCancelando(false);
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/pedidos/listagem">
                    Pedidos
                </BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <div className="pedido-titlebar">
                <h2 className="title pedido-titlebar__title">
                    Pedido - Cód. {pedido?.id} - Total:{" "}
                    <span className={`title ${loadingTotal && "title--loading"}`}>
                        {pedido?.valor.toLocaleString("pt-br", {
                            minimumFractionDigits: 2,
                            style: "currency",
                            currency: "BRL",
                        })}
                    </span>
                </h2>
                <Button style="secondary" onClick={gerarPdf} loading={loadingPdf}>
                    Visualizar pdf <FontAwesomeIcon icon={faPrint} />
                </Button>
                <Button
                    onClick={() => modalRef.current?.toggle()}
                    loading={loadingPdf}
                >
                    Adicionar produto <FontAwesomeIcon icon={faPlus} />
                </Button>
                {pedido && pedido.status !== "cancelado" && (
                    <Button
                        style="secondary"
                        className="pedido-titlebar__cancelar"
                        onClick={cancelarPedido}
                        loading={cancelando}
                    >
                        <FontAwesomeIcon icon={faBan} /> Cancelar pedido
                    </Button>
                )}
            </div>

            {pedido ? (
                <PedidosStatusCarrossel
                    pedido={pedido}
                    onTransicionado={(pedidoAtualizado) => setPedido(pedidoAtualizado)}
                />
            ) : (
                <PedidosStatusCarrosselSkeleton />
            )}

            <form onSubmit={handleSubmit(onSubmit)}>
                <div className="form__group form__group--between">
                    <Select
                        name="usuario_id"
                        register={register}
                        errorMessage={errors.usuario_id?.message}
                        label="Cliente"
                    >
                        <option>
                            {usuariosLoading ? "Carregando..." : "Selecionar"}
                        </option>
                        {usuarios.map((usuario) => (
                            <option key={usuario.id} value={usuario.id}>
                                {usuario.nome}
                            </option>
                        ))}
                    </Select>
                    <TextInput
                        register={register}
                        name="nome"
                        label="Nome"
                        errorMessage={errors.nome?.message}
                    />
                    <Controller
                        control={control}
                        name="telefone"
                        render={({ field }) => {
                            return (
                                <ReactInputMask
                                    maskChar={null}
                                    {...field}
                                    mask={
                                        field.value?.replace(
                                            new RegExp(/_/, "g"),
                                            "2"
                                        ).length > 14
                                            ? "(99) 99999-9999"
                                            : "(99) 9999-99999"
                                    }
                                >
                                    {(inputProps: any) => (
                                        <TextInput
                                            {...inputProps}
                                            label="Telefone"
                                            errorMessage={
                                                errors.telefone?.message
                                            }
                                        />
                                    )}
                                </ReactInputMask>
                            );
                        }}
                    />
                </div>
                <div
                    className="form__group"
                    style={{ justifyContent: "flex-end" }}
                >
                    <Button styles={{ flex: 0 }} loading={loading}>
                        Atualizar
                    </Button>
                </div>
            </form>

            <Table
                ref={tableRef}
                id={false}
                url={`pedidos/${id}/produtos/table`}
                deleteUrl={(produtoId: number) =>
                    `pedidos/produtos/${produtoId}`
                }
                onRemove={(produto) => {
                    updateTotal(
                        -produto.quantidade * (produto.quantidades?.price ?? 0)
                    );
                }}
                columns={[
                    {
                        Header: "Título",
                        accessor: "title",
                        Cell: function (cell: any) {
                            return cell.row.original.brinde ? (
                                <>
                                    <strong>[Brinde]</strong> {cell.value}
                                </>
                            ) : cell.row.original.variacoes_resumo ? (
                                <>
                                    {cell.value}
                                    <br />
                                    <small style={{ fontSize: "0.8em", color: "#6c6c6c" }}>
                                        {/* uma combinação por linha; o resumo em texto vira sopa na coluna estreita */}
                                        {(cell.row.original.variacoes ?? []).map(
                                            (v: { opcoes: string[]; quantidade: number }, i: number) => (
                                                <div key={i}>
                                                    {v.quantidade}× {v.opcoes.join(" / ")}
                                                </div>
                                            )
                                        )}
                                        {cell.row.original.variacoes_resumo.includes("total ajustado") && (
                                            <div>(total ajustado para {cell.row.original.quantidade})</div>
                                        )}
                                    </small>
                                </>
                            ) : (
                                cell.value
                            );
                        },
                    },
                    {
                        Header: "Categoria",
                        accessor: "categoria.title",
                    },
                    {
                        Header: "Pacote",
                        accessor: "quantidades.label",
                    },
                    {
                        Header: "Quantidade",
                        accessor: "quantidade",
                        Cell: function (cell: any) {
                            return (
                                <div style={{ width: "80%" }}>
                                    <TextInput
                                        name="quantidade"
                                        onChange={(e) =>
                                            updateQuantidade(
                                                e,
                                                cell.row.original
                                            )
                                        }
                                        defaultValue={cell.value}
                                        type="number"
                                    />
                                </div>
                            );
                        },
                    },
                    {
                        Header: "Valor unitário (R$)",
                        accessor: "quantidades.price",
                        Cell: function (cell: any) {
                            return (cell.value ?? 0).toLocaleString("pt-br", {
                                minimumFractionDigits: 2,
                            });
                        },
                    },
                ]}
            />
            <Modal ref={modalRef}>
                <Table
                    id={false}
                    actions={false}
                    url="produtos/table"
                    columns={[
                        {
                            Header: "Título",
                            accessor: "title",
                            maxWidth: 100,
                        },
                        {
                            Header: "Preço (R$)",
                            accessor: "quantidade.price",
                            maxWidth: 60,
                            Cell: function (cell: any) {
                                const quantidade = cell.row.original.quantidade;
    
                                return quantidade ? (
                                    <p style={{ textAlign: "right" }}>
                                        {quantidade.price.toLocaleString(
                                            "pt-br",
                                            { minimumFractionDigits: 2 }
                                        )}
                                    </p>
                                ) : 'Não possui preço';
                            },
                        },
                        {
                            Header: "Acões",
                            accessor: "id",
                            maxWidth: 150,
                            Cell: function (cell: any) {
                                const row = cell.row.original;
                                return (
                                    <form
                                        onSubmit={(e) =>
                                            adicionarProduto(e, row.id)
                                        }
                                        className="form__group"
                                        style={{
                                            alignItems: "center",
                                            marginLeft: 10,
                                            flexWrap: "nowrap",
                                        }}
                                    >
                                        <Select
                                            name={`quantidade_produto_id[${row.id}]`}
                                            register={register}
                                            style={{ minWidth: "auto" }}
                                            errorMessage={
                                                errors.usuario_id?.message
                                            }
                                        >
                                            {row.quantidades.map(
                                                (quantidade: any) => (
                                                    <option
                                                        key={quantidade.id}
                                                        value={quantidade.id}
                                                    >
                                                        {quantidade.label}
                                                    </option>
                                                )
                                            )}
                                        </Select>
                                        <TextInput
                                            type="number"
                                            name={`quantidade[${row.id}]`}
                                            style={{ minWidth: "80px" }}
                                            defaultValue={"1"}
                                        />
                                        <Button type="submit">Adicionar</Button>
                                    </form>
                                );
                            },
                        },
                    ]}
                />
            </Modal>
        </Content>
    );
};
