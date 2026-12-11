import { useEffect, useState } from "react";
import api from "@cms/api";
import { Card, Spinner, Tag } from "@components";
import {
    intervaloDoPreset,
    PERIODO_OPCOES,
    PeriodoPreset,
} from "../Recomendacoes/periodo";
import { CuponsSerieChart, ResgateDia } from "./CuponsSerieChart";
import {
    formatarData,
    formatarDescontoBRL,
    preencherSerieDias,
} from "./cupomHelpers";
import "./Cupons.sass";

interface CuponsMetricasTabProps {
    id: number;
}

type UsoResgate = {
    convidado: boolean;
    cliente: string | null;
    contato: string | null;
    pedido_id: number | null;
    desconto: string | number | null;
    data: string | null;
};

type UsosResponse = {
    resumo: {
        total_usos: number;
        // null quando há resgates mas nenhum pedido tem desconto persistido
        // (não computável) — o KPI mostra "—" em vez de um falso R$ 0,00.
        desconto_total: string | number | null;
        clientes_unicos: number;
    };
    serie: ResgateDia[];
    usos: UsoResgate[];
};

export const CuponsMetricasTab = ({ id }: CuponsMetricasTabProps) => {
    const [loading, setLoading] = useState(true);
    const [dados, setDados] = useState<UsosResponse | null>(null);
    const [periodo, setPeriodo] = useState<PeriodoPreset>("30");

    useEffect(() => {
        let mounted = true;
        setLoading(true);

        const { de, ate } = intervaloDoPreset(periodo);

        api.get<UsosResponse>(`cupons/${id}/usos`, {
            params: { de: de || undefined, ate: ate || undefined },
        })
            .then((response) => {
                if (mounted) setDados(response.data);
            })
            .finally(() => {
                if (mounted) setLoading(false);
            });

        return () => {
            mounted = false;
        };
    }, [id, periodo]);

    const seletorPeriodo = (
        <div
            className="cupons__periodo-toggle"
            role="tablist"
            aria-label="Período"
        >
            {PERIODO_OPCOES.map((opcao) => (
                <button
                    key={opcao.valor}
                    type="button"
                    role="tab"
                    aria-selected={periodo === opcao.valor}
                    className={`cupons__periodo-btn ${
                        periodo === opcao.valor
                            ? "cupons__periodo-btn--active"
                            : ""
                    }`}
                    onClick={() => setPeriodo(opcao.valor)}
                >
                    {opcao.label}
                </button>
            ))}
        </div>
    );

    if (loading || !dados) {
        return (
            <div className="cupons__loader">
                <Spinner />
            </div>
        );
    }

    const { resumo, serie, usos } = dados;

    // Eixo temporal honesto: dias sem resgate entram com 0 em vez de sumirem
    // (categórico esconderia a densidade real). O intervalo vem do preset;
    // em "tudo" usa o min/max da própria série.
    const { de, ate } = intervaloDoPreset(periodo);
    const serieCompleta = preencherSerieDias(serie, de, ate, (dia) => ({
        dia,
        resgates: 0,
        desconto: 0,
    }));

    return (
        <div className="cupons__metricas">
            <div className="cupons__metricas-header">{seletorPeriodo}</div>

            <div className="cupons__kpis">
                <div className="cupons__kpi">
                    <span className="cupons__kpi-valor">
                        {resumo.total_usos}
                    </span>
                    <span className="cupons__kpi-label">Resgates</span>
                </div>
                <div
                    className="cupons__kpi"
                    title="Compradores distintos: clientes logados e convidados (por nome/telefone)"
                >
                    <span className="cupons__kpi-valor">
                        {resumo.clientes_unicos}
                    </span>
                    <span className="cupons__kpi-label">
                        Compradores únicos
                    </span>
                </div>
                <div
                    className="cupons__kpi"
                    title={
                        resumo.desconto_total == null
                            ? "Os pedidos deste período não têm desconto registrado — valor não computável."
                            : undefined
                    }
                >
                    <span className="cupons__kpi-valor">
                        {resumo.desconto_total == null
                            ? "—"
                            : formatarDescontoBRL(resumo.desconto_total)}
                    </span>
                    <span className="cupons__kpi-label">Desconto gerado</span>
                </div>
            </div>

            <Card span="full" title="Resgates por dia">
                {serie.length === 0 ? (
                    <p className="cupons__vazio">
                        Nenhum resgate no período. Os resgates aparecem aqui
                        quando clientes usarem o cupom no checkout.
                    </p>
                ) : (
                    <CuponsSerieChart serie={serieCompleta} />
                )}
            </Card>

            <Card span="full" title="Resgates">
                {resumo.total_usos === 0 ? (
                    <p className="cupons__vazio">
                        Nenhum resgate no período. Os resgates aparecem aqui
                        quando clientes usarem o cupom no checkout.
                    </p>
                ) : (
                    <table className="cupons__resgates-tabela">
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Contato</th>
                                <th>Pedido</th>
                                <th>Desconto</th>
                                <th>Data</th>
                            </tr>
                        </thead>
                        <tbody>
                            {usos.map((uso, i) => (
                                <tr key={i}>
                                    <td>
                                        <span className="cupons__resgates-cliente">
                                            {uso.cliente ?? "—"}
                                            <Tag
                                                style={
                                                    uso.convidado
                                                        ? "warning"
                                                        : "info"
                                                }
                                            >
                                                {uso.convidado
                                                    ? "Convidado"
                                                    : "Cliente"}
                                            </Tag>
                                        </span>
                                    </td>
                                    <td>{uso.contato ?? "—"}</td>
                                    <td>{uso.pedido_id ?? "—"}</td>
                                    <td>
                                        {uso.desconto == null
                                            ? "—"
                                            : formatarDescontoBRL(uso.desconto)}
                                    </td>
                                    <td>{formatarData(uso.data)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Card>
        </div>
    );
};
