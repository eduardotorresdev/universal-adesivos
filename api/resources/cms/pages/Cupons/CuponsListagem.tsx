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
import {
    faMagnifyingGlass,
    faPencil,
    faTicket,
    faTrash,
} from "@fortawesome/free-solid-svg-icons";
import {
    descreverLimites,
    formatarData,
    formatarValorCupom,
    montarPayloadToggleAtivo,
    CupomRow,
} from "./cupomHelpers";
import "./Cupons.sass";

// Paleta do CMS ($primary-color / $grey) para o SweetAlert, que não lê Sass.
const SWAL_CONFIRMAR = "#ff870f";
const SWAL_CANCELAR = "#9da5b1";

export const CuponsListagem = () => {
    const tableRef = useRef<{ update: () => void }>(null);

    const alternarAtivo = async (row: CupomRow) => {
        try {
            await api.put(`cupons/${row.id}`, montarPayloadToggleAtivo(row));
            toast.success(
                `Cupom ${row.codigo} ${row.ativo ? "desativado" : "ativado"}`
            );
            tableRef.current?.update();
        } catch (e) {
            toast.error("Ocorreu um erro ao atualizar o cupom");
        }
    };

    const removerCupom = async (row: CupomRow) => {
        // Busca os resgates antes de confirmar: remover um cupom já usado
        // merece um aviso mais forte que o genérico.
        let totalResgates = 0;
        try {
            const response = await api.get(`cupons/${row.id}/usos`);
            totalResgates = response.data?.resumo?.total_usos ?? 0;
        } catch (e) {
            // Sem métricas disponíveis, segue com a confirmação padrão.
        }

        Swal.fire({
            titleText: `Remover o cupom ${row.codigo}?`,
            html:
                totalResgates > 0
                    ? `Este cupom já tem <strong>${totalResgates} resgate${
                          totalResgates > 1 ? "s" : ""
                      }</strong> registrado${
                          totalResgates > 1 ? "s" : ""
                      }. Ele deixa de valer no checkout imediatamente; os descontos já aplicados nos pedidos são mantidos.`
                    : "Ele deixa de valer no checkout imediatamente.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, remover cupom",
            confirmButtonColor: SWAL_CONFIRMAR,
            cancelButtonText: "Cancelar",
            cancelButtonColor: SWAL_CANCELAR,
            showLoaderOnConfirm: true,
            preConfirm: async () => {
                try {
                    const response = await api.delete(`cupons/${row.id}`);
                    tableRef.current?.update();
                    return response.data;
                } catch (error: any) {
                    Swal.showValidationMessage(
                        `Ocorreu um erro ao remover o cupom: ${error.response?.data?.message}`
                    );
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then((result) => {
            // Toast em vez de um segundo modal: a confirmação já aconteceu,
            // o sucesso não precisa de mais um clique em "OK".
            if (result.isConfirmed) {
                toast.success(`Cupom ${row.codigo} removido`);
            }
        });
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Cupons</BreadcrumbItem>
            </Breadcrumb>

            <div className="cupons__page-header">
                <div>
                    <h2 className="title">Cupons</h2>
                    <p>
                        Cupons de desconto disponíveis para uso no checkout.
                        Use a chave na coluna Ativo para ligar ou desligar um
                        cupom sem sair da listagem.
                    </p>
                </div>
                <Button link to="/cupons/cadastro" style="primary">
                    Novo cupom
                </Button>
            </div>

            <Table
                ref={tableRef}
                url="cupons/table"
                id={false}
                actions={false}
                orderBy={{ column: "id", dir: "desc" }}
                emptyState={() => (
                    <div className="cupons__empty">
                        <FontAwesomeIcon icon={faTicket} />
                        <h3>Nenhum cupom por aqui ainda</h3>
                        <p>
                            Crie um código de desconto e ele passa a valer no
                            checkout na hora — com validade, valor mínimo e
                            limites de uso opcionais.
                        </p>
                        <Button link to="/cupons/cadastro" style="primary">
                            Criar primeiro cupom
                        </Button>
                    </div>
                )}
                emptySearchState={(busca: string) => (
                    <div className="cupons__empty">
                        <FontAwesomeIcon icon={faMagnifyingGlass} />
                        <h3>Nenhum cupom encontrado para “{busca}”</h3>
                        <p>
                            Confira se o código foi digitado certo ou limpe a
                            busca para ver todos os cupons.
                        </p>
                    </div>
                )}
                columns={[
                    {
                        Header: "Código",
                        accessor: "codigo",
                    },
                    {
                        Header: "Tipo/Valor",
                        accessor: "valor",
                        Cell: function (cell: any) {
                            const row: CupomRow = cell.row.original;
                            return formatarValorCupom(row.tipo, row.valor);
                        },
                    },
                    {
                        Header: "Validade",
                        accessor: "validade",
                        Cell: function (cell: any) {
                            const row: CupomRow = cell.row.original;
                            return row.validade
                                ? formatarData(row.validade)
                                : "Sem validade";
                        },
                    },
                    {
                        Header: "Limites",
                        accessor: "usos_por_cliente",
                        Cell: function (cell: any) {
                            const row: CupomRow = cell.row.original;
                            return descreverLimites(
                                row.usos_por_cliente,
                                row.usos_totais
                            );
                        },
                    },
                    {
                        Header: "Ativo",
                        accessor: "ativo",
                        maxWidth: 110,
                        Cell: function (cell: any) {
                            const row: CupomRow = cell.row.original;
                            return (
                                <Switch
                                    checked={row.ativo}
                                    onChange={() => alternarAtivo(row)}
                                    title={`Clique para ${
                                        row.ativo ? "desativar" : "ativar"
                                    } o cupom ${row.codigo}`}
                                    label={`${
                                        row.ativo ? "Desativar" : "Ativar"
                                    } o cupom ${row.codigo}`}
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
                            const row: CupomRow = cell.row.original;
                            return (
                                <div className="cupons__acoes">
                                    <Link
                                        className="button button--primary"
                                        title={`Editar o cupom ${row.codigo}`}
                                        aria-label={`Editar o cupom ${row.codigo}`}
                                        to={`/cupons/cadastro/${row.id}`}
                                    >
                                        <FontAwesomeIcon icon={faPencil} />
                                    </Link>
                                    <Button
                                        style="secondary"
                                        onClick={() => removerCupom(row)}
                                    >
                                        <FontAwesomeIcon icon={faTrash} />
                                    </Button>
                                </div>
                            );
                        },
                    },
                ]}
            />
        </Content>
    );
};
