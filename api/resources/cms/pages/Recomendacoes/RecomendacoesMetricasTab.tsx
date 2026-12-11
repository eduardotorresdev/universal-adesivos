import { useEffect, useState } from "react";
import api from "@cms/api";
import { Card, Spinner } from "@components";
import {
    formatarDiaBR,
    formatarTaxa,
    Funil,
    SerieDia,
    taxaConversaoDia,
} from "./funil";
import { FunilBar } from "./FunilBar";
import { SerieChart } from "./SerieChart";
import {
    intervaloDoPreset,
    PERIODO_OPCOES,
    PeriodoPreset,
} from "./periodo";

interface RecomendacoesMetricasTabProps {
    id: number;
}

type MetricasRegraResponse = {
    funil: Funil;
    serie: SerieDia[];
};

export const RecomendacoesMetricasTab = ({
    id,
}: RecomendacoesMetricasTabProps) => {
    const [loading, setLoading] = useState(true);
    const [dados, setDados] = useState<MetricasRegraResponse | null>(null);
    const [periodo, setPeriodo] = useState<PeriodoPreset>("30");

    useEffect(() => {
        let mounted = true;
        setLoading(true);

        const { de, ate } = intervaloDoPreset(periodo);

        api.get<MetricasRegraResponse>(`recomendacoes/${id}/metricas`, {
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
            className="recomendacoes__periodo-toggle"
            role="tablist"
            aria-label="Período"
        >
            {PERIODO_OPCOES.map((opcao) => (
                <button
                    key={opcao.valor}
                    type="button"
                    role="tab"
                    aria-selected={periodo === opcao.valor}
                    className={`recomendacoes__periodo-btn ${
                        periodo === opcao.valor
                            ? "recomendacoes__periodo-btn--active"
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
            <div className="recomendacoes__loader">
                <Spinner />
            </div>
        );
    }

    const { funil, serie } = dados;

    return (
        <div className="recomendacoes__metricas">
            <Card span="full" title="Funil de conversão" action={seletorPeriodo}>
                <div className="recomendacoes__hero">
                    <div className="recomendacoes__hero-kpi">
                        <span className="recomendacoes__hero-valor">
                            {formatarTaxa(funil.headline)}
                        </span>
                        <span className="recomendacoes__hero-label">
                            Conversão / Vista
                        </span>
                        <span className="recomendacoes__hero-sub">
                            {funil.conversao.toLocaleString("pt-BR")} conversões
                            em {funil.vista.toLocaleString("pt-BR")} exibições
                        </span>
                    </div>
                    <div className="recomendacoes__hero-funil">
                        <FunilBar funil={funil} />
                    </div>
                </div>
            </Card>

            <Card span="full" title="Série diária">
                {serie.length === 0 ? (
                    <p className="recomendacoes__mini-vazio">
                        Sem eventos no período
                    </p>
                ) : (
                    <>
                        <SerieChart serie={serie} />
                        <details className="recomendacoes__detalhe-serie">
                            <summary>Ver tabela de dados</summary>
                            <table className="recomendacoes__serie-tabela">
                                <thead>
                                    <tr>
                                        <th>Dia</th>
                                        <th>Disparo</th>
                                        <th>Servida</th>
                                        <th>Vista</th>
                                        <th>Conversão</th>
                                        <th>Conv. / Vista</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {serie.map((dia) => (
                                        <tr key={dia.dia}>
                                            <td>{formatarDiaBR(dia.dia)}</td>
                                            <td>{dia.disparo}</td>
                                            <td>{dia.servida}</td>
                                            <td>{dia.vista}</td>
                                            <td>{dia.conversao}</td>
                                            <td>
                                                {formatarTaxa(
                                                    taxaConversaoDia(dia)
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </details>
                    </>
                )}
            </Card>
        </div>
    );
};
