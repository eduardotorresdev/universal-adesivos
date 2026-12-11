import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";
import api from "@cms/api";
import { Button, Switch } from "@components";
import { useRef, useState } from "react";
import { Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faChevronDown,
    faChevronUp,
} from "@fortawesome/free-solid-svg-icons";
import { toast } from "react-toastify";
import {
    descreverGatilho,
    montarPayloadPrioridade,
    montarPayloadToggleAtivo,
    RecomendacaoRow,
} from "./recomendacaoRowHelpers";
import "./Recomendacoes.sass";

export const RecomendacoesListagem = () => {
    const tableRef = useRef<{ update: () => void }>(null);

    const alternarAtivo = async (row: RecomendacaoRow) => {
        try {
            await api.put(
                `recomendacoes/${row.id}`,
                montarPayloadToggleAtivo(row)
            );
            tableRef.current?.update();
        } catch (e) {
            toast.error("Ocorreu um erro ao atualizar a recomendação");
        }
    };

    const alterarPrioridade = async (
        row: RecomendacaoRow,
        prioridade: number
    ) => {
        try {
            await api.put(
                `recomendacoes/${row.id}`,
                montarPayloadPrioridade(row, prioridade)
            );
            tableRef.current?.update();
        } catch (e) {
            toast.error("Não foi possível atualizar a prioridade");
            throw e;
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Recomendações</BreadcrumbItem>
            </Breadcrumb>

            <div className="recomendacoes__page-header">
                <div>
                    <h2 className="title">Recomendações</h2>
                    <p>
                        Regras de sugestão de compra disparadas no carrinho.
                        Clique no gatilho para ver as métricas de cada regra.
                    </p>
                </div>
                <Button link to="/recomendacoes/cadastro" style="primary">
                    Nova recomendação
                </Button>
            </div>

            <Table
                ref={tableRef}
                url="recomendacoes/table"
                id={false}
                orderBy={{ column: "prioridade", dir: "desc" }}
                editUrl={(id: number) => `recomendacoes/cadastro/${id}`}
                deleteUrl={(id: number) => `recomendacoes/${id}`}
                columns={[
                    {
                        Header: "Gatilho",
                        accessor: "gatilho_tipo",
                        Cell: function (cell: any) {
                            const row: RecomendacaoRow = cell.row.original;
                            return (
                                <Link to={`/recomendacoes/${row.id}`}>
                                    {descreverGatilho(row)}
                                </Link>
                            );
                        },
                    },
                    {
                        Header: "Produto recomendado",
                        accessor: "produto_recomendado.title",
                    },
                    {
                        Header: (
                            <span title="Maior prioridade dispara primeiro quando mais de uma regra é elegível.">
                                Prioridade ⓘ
                            </span>
                        ),
                        accessor: "prioridade",
                        maxWidth: 130,
                        Cell: function (cell: any) {
                            const row: RecomendacaoRow = cell.row.original;
                            return (
                                <PrioridadeCell
                                    row={row}
                                    onSave={alterarPrioridade}
                                />
                            );
                        },
                    },
                    {
                        Header: "Ativo",
                        accessor: "ativo",
                        maxWidth: 110,
                        Cell: function (cell: any) {
                            const row: RecomendacaoRow = cell.row.original;
                            return (
                                <Switch
                                    checked={row.ativo}
                                    onChange={() => alternarAtivo(row)}
                                    title={`Clique para ${
                                        row.ativo ? "desativar" : "ativar"
                                    } esta recomendação`}
                                    label={`${
                                        row.ativo ? "Desativar" : "Ativar"
                                    } esta recomendação`}
                                />
                            );
                        },
                    },
                ]}
            />
        </Content>
    );
};

interface PrioridadeCellProps {
    row: RecomendacaoRow;
    onSave: (row: RecomendacaoRow, prioridade: number) => Promise<void>;
}

// Stepper de prioridade: ↑ sobe, ↓ desce (mínimo 0). Cada clique faz o PUT e
// recarrega a tabela (ordenada por prioridade desc), então a linha se reordena
// naturalmente. Sem input livre — só incremento/decremento.
const PrioridadeCell = ({ row, onSave }: PrioridadeCellProps) => {
    const [salvando, setSalvando] = useState(false);

    const ajustar = async (delta: number) => {
        const novo = row.prioridade + delta;
        if (novo < 0 || salvando) return;

        setSalvando(true);
        try {
            await onSave(row, novo);
        } catch (e) {
            // erro já sinalizado por toast em onSave
        } finally {
            setSalvando(false);
        }
    };

    return (
        <div className="recomendacoes__prioridade">
            <span className="recomendacoes__prioridade-valor">
                {row.prioridade}
            </span>
            <div className="recomendacoes__prioridade-steps">
                <button
                    type="button"
                    aria-label="Aumentar prioridade"
                    className="recomendacoes__prioridade-btn"
                    disabled={salvando}
                    onClick={() => ajustar(1)}
                >
                    <FontAwesomeIcon icon={faChevronUp} />
                </button>
                <button
                    type="button"
                    aria-label="Diminuir prioridade"
                    className="recomendacoes__prioridade-btn"
                    disabled={salvando || row.prioridade <= 0}
                    onClick={() => ajustar(-1)}
                >
                    <FontAwesomeIcon icon={faChevronDown} />
                </button>
            </div>
        </div>
    );
};
