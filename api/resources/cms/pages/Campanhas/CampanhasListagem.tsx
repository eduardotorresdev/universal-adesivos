import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";
import api from "@cms/api";
import { Button, Tag } from "@components";
import { useRef } from "react";
import { Link } from "react-router-dom";
import { toast } from "react-toastify";
import Swal from "sweetalert2";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faBullhorn,
    faEye,
    faMagnifyingGlass,
    faPencil,
    faTrash,
} from "@fortawesome/free-solid-svg-icons";
import {
    CampanhaRow,
    descreverAgendamento,
    descreverAlvo,
    descreverCanais,
    descreverEnvio,
    statusCampanha,
} from "./campanhaHelpers";
import "./Campanhas.sass";

const SWAL_CONFIRMAR = "#ff870f";
const SWAL_CANCELAR = "#9da5b1";

export const CampanhasListagem = () => {
    const tableRef = useRef<{ update: () => void }>(null);

    const removerCampanha = async (row: CampanhaRow) => {
        Swal.fire({
            titleText: `Remover a campanha "${row.titulo}"?`,
            html: row.status === "falhou" ? "O envio desta campanha falhou; ela sairá da lista." : "Esta campanha é um rascunho e será removida.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, remover campanha",
            confirmButtonColor: SWAL_CONFIRMAR,
            cancelButtonText: "Cancelar",
            cancelButtonColor: SWAL_CANCELAR,
            showLoaderOnConfirm: true,
            preConfirm: async () => {
                try {
                    const response = await api.delete(`campanhas/${row.id}`);
                    tableRef.current?.update();
                    return response.data;
                } catch (error: any) {
                    Swal.showValidationMessage(
                        `Ocorreu um erro ao remover a campanha: ${error.response?.data?.message}`
                    );
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then((result) => {
            if (result.isConfirmed) {
                toast.success(`Campanha "${row.titulo}" removida`);
            }
        });
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Campanhas</BreadcrumbItem>
            </Breadcrumb>

            <div className="campanhas__page-header">
                <div>
                    <h2 className="title">Campanhas</h2>
                    <p>
                        Campanhas de divulgação por WhatsApp e notificações no
                        app. Aqui você cria, testa e envia as campanhas.
                    </p>
                </div>
                <Button link to="/campanhas/cadastro" style="primary">
                    Nova campanha
                </Button>
            </div>

            <Table
                ref={tableRef}
                url="campanhas/table"
                id={false}
                actions={false}
                orderBy={{ column: "id", dir: "desc" }}
                emptyState={() => (
                    <div className="campanhas__empty">
                        <FontAwesomeIcon icon={faBullhorn} />
                        <h3>Nenhuma campanha por aqui ainda</h3>
                        <p>
                            Crie uma campanha para divulgar produtos e promoções
                            por WhatsApp e notificações no app.
                        </p>
                        <Button link to="/campanhas/cadastro" style="primary">
                            Criar primeira campanha
                        </Button>
                    </div>
                )}
                emptySearchState={(busca: string) => (
                    <div className="campanhas__empty">
                        <FontAwesomeIcon icon={faMagnifyingGlass} />
                        <h3>Nenhuma campanha encontrada para “{busca}”</h3>
                        <p>
                            Confira se o título foi digitado certo ou limpe a
                            busca para ver todas as campanhas.
                        </p>
                    </div>
                )}
                columns={[
                    {
                        Header: "Título",
                        accessor: "titulo",
                    },
                    {
                        Header: "Canais",
                        accessor: "canais",
                        Cell: function (cell: any) {
                            const row: CampanhaRow = cell.row.original;
                            return descreverCanais(row.canais);
                        },
                    },
                    {
                        Header: "Alvo",
                        accessor: "alvo_modo",
                        Cell: function (cell: any) {
                            const row: CampanhaRow = cell.row.original;
                            return descreverAlvo(row);
                        },
                    },
                    {
                        Header: "Agendamento",
                        accessor: "agendamento_tipo",
                        Cell: function (cell: any) {
                            const row: CampanhaRow = cell.row.original;
                            return descreverAgendamento(row);
                        },
                    },
                    {
                        Header: "Status",
                        accessor: "status",
                        Cell: function (cell: any) {
                            const row: CampanhaRow = cell.row.original;
                            const status = statusCampanha(row.status);
                            return (
                                <div className="campanhas__status">
                                    <Tag style={status.estilo}>{status.rotulo}</Tag>
                                    {row.status === "enviada" && <small>{descreverEnvio(row)}</small>}
                                </div>
                            );
                        },
                    },
                    {
                        Header: "Ações",
                        accessor: "id",
                        id: "acoes",
                        width: 120,
                        Cell: function (cell: any) {
                            const row: CampanhaRow = cell.row.original;
                            // Enviada (ou em envio) não se edita nem remove (#102): só abre para ver. Falhou pode ser removida.
                            const rascunho = row.status === "rascunho";
                            const acao = `${rascunho ? "Editar" : "Ver"} a campanha ${row.titulo}`;
                            return (
                                <div className="campanhas__acoes">
                                    <Link
                                        className="button button--primary"
                                        title={acao}
                                        aria-label={acao}
                                        to={`/campanhas/cadastro/${row.id}`}
                                    >
                                        <FontAwesomeIcon icon={rascunho ? faPencil : faEye} />
                                    </Link>
                                    {(rascunho || row.status === "falhou") && (
                                        <Button
                                            style="secondary"
                                            onClick={() => removerCampanha(row)}
                                        >
                                            <FontAwesomeIcon icon={faTrash} />
                                        </Button>
                                    )}
                                </div>
                            );
                        },
                    },
                ]}
            />
        </Content>
    );
};
