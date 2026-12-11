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
import { faChevronDown, faChevronUp } from "@fortawesome/free-solid-svg-icons";
import { toast } from "react-toastify";
import {
    BrindeRow,
    descreverBrinde,
    descreverCondicao,
    descreverLimite,
    descreverPublico,
    montarPayloadPrioridade,
    montarPayloadToggleAtivo,
} from "./brindeRowHelpers";
import "./Brindes.sass";

export const BrindesListagem = () => {
    const tableRef = useRef<{ update: () => void }>(null);

    const alternarAtivo = async (row: BrindeRow) => {
        try {
            await api.put(`brindes/${row.id}`, montarPayloadToggleAtivo(row));
            tableRef.current?.update();
        } catch (e) {
            toast.error("Ocorreu um erro ao atualizar o brinde");
        }
    };

    const alterarPrioridade = async (row: BrindeRow, prioridade: number) => {
        try {
            await api.put(
                `brindes/${row.id}`,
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
                <BreadcrumbItem>Brindes</BreadcrumbItem>
            </Breadcrumb>

            <div className="brindes__page-header">
                <div>
                    <h2 className="title">Brindes</h2>
                    <p>
                        Regras de compre-e-ganhe disparadas no carrinho. Clique
                        na condição para editar a regra.
                    </p>
                </div>
                <Button link to="/brindes/cadastro" style="primary">
                    Novo brinde
                </Button>
            </div>

            <Table
                ref={tableRef}
                url="brindes/table"
                id={false}
                orderBy={{ column: "prioridade", dir: "desc" }}
                editUrl={(id: number) => `brindes/cadastro/${id}`}
                deleteUrl={(id: number) => `brindes/${id}`}
                columns={[
                    {
                        Header: "Nome",
                        accessor: "nome",
                    },
                    {
                        Header: "Condição",
                        accessor: "condicao_tipo",
                        Cell: function (cell: any) {
                            const row: BrindeRow = cell.row.original;
                            return (
                                <Link to={`/brindes/cadastro/${row.id}`}>
                                    {descreverCondicao(row)}
                                </Link>
                            );
                        },
                    },
                    {
                        Header: "Brinde",
                        accessor: "brinde_produto_id",
                        Cell: function (cell: any) {
                            const row: BrindeRow = cell.row.original;
                            return descreverBrinde(row);
                        },
                    },
                    {
                        Header: "Público",
                        accessor: "publico",
                        Cell: function (cell: any) {
                            const row: BrindeRow = cell.row.original;
                            return descreverPublico(row);
                        },
                    },
                    {
                        Header: "Limite",
                        accessor: "limite_total",
                        Cell: function (cell: any) {
                            const row: BrindeRow = cell.row.original;
                            return descreverLimite(row);
                        },
                    },
                    {
                        Header: (
                            <span title="Maior prioridade dispara primeiro quando mais de um brinde é elegível.">
                                Prioridade ⓘ
                            </span>
                        ),
                        accessor: "prioridade",
                        maxWidth: 130,
                        Cell: function (cell: any) {
                            const row: BrindeRow = cell.row.original;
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
                            const row: BrindeRow = cell.row.original;
                            return (
                                <Switch
                                    checked={row.ativo}
                                    onChange={() => alternarAtivo(row)}
                                    title={`Clique para ${
                                        row.ativo ? "desativar" : "ativar"
                                    } este brinde`}
                                    label={`${
                                        row.ativo ? "Desativar" : "Ativar"
                                    } este brinde`}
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
    row: BrindeRow;
    onSave: (row: BrindeRow, prioridade: number) => Promise<void>;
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
        <div className="brindes__prioridade">
            <span className="brindes__prioridade-valor">{row.prioridade}</span>
            <div className="brindes__prioridade-steps">
                <button
                    type="button"
                    aria-label="Aumentar prioridade"
                    className="brindes__prioridade-btn"
                    disabled={salvando}
                    onClick={() => ajustar(1)}
                >
                    <FontAwesomeIcon icon={faChevronUp} />
                </button>
                <button
                    type="button"
                    aria-label="Diminuir prioridade"
                    className="brindes__prioridade-btn"
                    disabled={salvando || row.prioridade <= 0}
                    onClick={() => ajustar(-1)}
                >
                    <FontAwesomeIcon icon={faChevronDown} />
                </button>
            </div>
        </div>
    );
};
