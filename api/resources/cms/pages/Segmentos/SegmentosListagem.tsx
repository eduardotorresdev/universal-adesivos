import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";
import api from "@cms/api";
import { Button, Switch } from "@components";
import { useRef } from "react";
import { Link } from "react-router-dom";
import { toast } from "react-toastify";
import Swal from "sweetalert2";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPencil, faTrash } from "@fortawesome/free-solid-svg-icons";
import {
    descreverClientes,
    descreverProdutos,
    ehErroSegmentoComProdutoVinculado,
    montarPayloadToggleAtivo,
    SegmentoRow,
} from "./segmentoRowHelpers";
import "./Segmentos.sass";

// Paleta do CMS ($primary-color / $grey) para o SweetAlert, que não lê Sass.
const SWAL_CONFIRMAR = "#ff870f";
const SWAL_CANCELAR = "#9da5b1";

export const SegmentosListagem = () => {
    const tableRef = useRef<{ update: () => void }>(null);

    const alternarAtivo = async (row: SegmentoRow) => {
        try {
            await api.put(`segmentos/${row.id}`, montarPayloadToggleAtivo(row));
            toast.success(
                `Segmento ${row.ativo ? "desativado" : "ativado"}`
            );
            tableRef.current?.update();
        } catch (e) {
            toast.error("Ocorreu um erro ao atualizar o segmento");
        }
    };

    // Delete custom (em vez do genérico do Table) para tratar o 409 do
    // backend — excluir segmento com produto vinculado é bloqueado (ADR 0015),
    // e o admin precisa de um CTA claro: desvincular os produtos antes.
    const removerSegmento = (row: SegmentoRow) => {
        Swal.fire({
            titleText: `Remover o segmento ${row.nome}?`,
            html: "Os clientes do roster serão desvinculados. Segmentos com produtos ou categorias exclusivas vinculados não podem ser removidos.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, remover segmento",
            confirmButtonColor: SWAL_CONFIRMAR,
            cancelButtonText: "Cancelar",
            cancelButtonColor: SWAL_CANCELAR,
            showLoaderOnConfirm: true,
            preConfirm: async () => {
                try {
                    const response = await api.delete(`segmentos/${row.id}`);
                    tableRef.current?.update();
                    return response.data;
                } catch (error: any) {
                    if (
                        ehErroSegmentoComProdutoVinculado(
                            error.response?.status
                        )
                    ) {
                        // O 409 tem mais de um motivo (produto, categoria exclusiva): a API diz qual.
                        Swal.showValidationMessage(
                            error.response?.data?.message ??
                                `O segmento ${row.nome} não pode ser removido.`
                        );
                    } else {
                        Swal.showValidationMessage(
                            `Ocorreu um erro ao remover o segmento: ${error.response?.data?.message}`
                        );
                    }
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then((result) => {
            if (result.isConfirmed) {
                toast.success(`Segmento ${row.nome} removido`);
            }
        });
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Segmentos</BreadcrumbItem>
            </Breadcrumb>

            <div className="segmentos__page-header">
                <div>
                    <h2 className="title">Segmentos</h2>
                    <p>
                        Grupos de clientes usados para tornar produtos
                        exclusivos. Um produto sem segmento vinculado
                        continua aberto a todos.
                    </p>
                </div>
                <Button link to="/segmentos/cadastro" style="primary">
                    Novo segmento
                </Button>
            </div>

            <Table
                ref={tableRef}
                url="segmentos/table"
                actions={false}
                columns={[
                    {
                        Header: "Nome",
                        accessor: "nome",
                    },
                    {
                        Header: "Clientes",
                        accessor: "clientes_count",
                        maxWidth: 120,
                        Cell: function (cell: any) {
                            const row: SegmentoRow = cell.row.original;
                            return descreverClientes(row);
                        },
                    },
                    {
                        Header: "Produtos",
                        accessor: "produtos_count",
                        maxWidth: 120,
                        Cell: function (cell: any) {
                            const row: SegmentoRow = cell.row.original;
                            return descreverProdutos(row);
                        },
                    },
                    {
                        Header: "Ativo",
                        accessor: "ativo",
                        maxWidth: 110,
                        Cell: function (cell: any) {
                            const row: SegmentoRow = cell.row.original;
                            return (
                                <Switch
                                    checked={row.ativo}
                                    onChange={() => alternarAtivo(row)}
                                    title={`Clique para ${
                                        row.ativo ? "desativar" : "ativar"
                                    } este segmento`}
                                    label={`${
                                        row.ativo ? "Desativar" : "Ativar"
                                    } este segmento`}
                                />
                            );
                        },
                    },
                    {
                        Header: "Ações",
                        accessor: "id",
                        id: "acoes",
                        width: 120,
                        Cell: function (cell: any) {
                            const row: SegmentoRow = cell.row.original;
                            return (
                                <div className="segmentos__acoes">
                                    <Link
                                        className="button button--primary"
                                        title={`Editar o segmento ${row.nome}`}
                                        aria-label={`Editar o segmento ${row.nome}`}
                                        to={`/segmentos/cadastro/${row.id}`}
                                    >
                                        <FontAwesomeIcon icon={faPencil} />
                                    </Link>
                                    <Button
                                        style="secondary"
                                        onClick={() => removerSegmento(row)}
                                    >
                                        <FontAwesomeIcon icon={faTrash} />
                                    </Button>
                                </div>
                            );
                        },
                    },
                ]}
                emptyState="Nenhum segmento cadastrado ainda."
            />
        </Content>
    );
};
