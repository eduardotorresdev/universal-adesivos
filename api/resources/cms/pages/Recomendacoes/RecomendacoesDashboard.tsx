import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faArrowRight,
    faWandMagicSparkles,
} from "@fortawesome/free-solid-svg-icons";
import api from "@cms/api";
import { Button, Card, Spinner } from "@components";
import { formatarTaxa, Funil, SerieDia } from "./funil";
import { FunilBar } from "./FunilBar";
import { SerieChart } from "./SerieChart";
import { descreverGatilho, RecomendacaoRow } from "./recomendacaoRowHelpers";
import { topPorConversao } from "./rankDashboard";
import {
    intervaloDoPreset,
    PERIODO_OPCOES,
    PeriodoPreset,
} from "./periodo";
import "./Recomendacoes.sass";

type PorRegra = Funil & { id: number; regra: RecomendacaoRow | null };
type PorProduto = Funil & {
    id: number;
    produto: { id: number; title: string } | null;
};

type MetricasDashboardResponse = {
    global: Funil;
    serie: SerieDia[];
    por_regra: PorRegra[];
    por_produto: PorProduto[];
};

const PERIODO_LABEL: Record<PeriodoPreset, string> = {
    "7": "últimos 7 dias",
    "30": "últimos 30 dias",
    "90": "últimos 90 dias",
    tudo: "todo o período",
};

export const RecomendacoesDashboard = () => {
    const [loading, setLoading] = useState(true);
    const [periodo, setPeriodo] = useState<PeriodoPreset>("30");
    const [dados, setDados] = useState<MetricasDashboardResponse | null>(null);

    useEffect(() => {
        let mounted = true;
        setLoading(true);

        const { de, ate } = intervaloDoPreset(periodo);

        api.get<MetricasDashboardResponse>("recomendacoes/metricas", {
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
    }, [periodo]);

    const topRegras = useMemo(
        () => (dados ? topPorConversao(dados.por_regra, 3) : []),
        [dados]
    );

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

    const semDados = !loading && dados && dados.global.disparo === 0;

    return (
        <Card
            span="full"
            icon={<FontAwesomeIcon icon={faWandMagicSparkles} />}
            title="Recomendações"
            subtitle={`Sugestões de compra no carrinho · ${PERIODO_LABEL[periodo]}`}
            action={seletorPeriodo}
            footer={
                <Link
                    to="/recomendacoes/listagem"
                    className="recomendacoes__footer-link"
                >
                    Gerenciar recomendações
                    <FontAwesomeIcon icon={faArrowRight} />
                </Link>
            }
        >
            {loading || !dados ? (
                <div className="recomendacoes__loader">
                    <Spinner />
                </div>
            ) : semDados ? (
                <div className="recomendacoes__vazio">
                    <FontAwesomeIcon
                        icon={faWandMagicSparkles}
                        className="recomendacoes__vazio-icone"
                    />
                    <h4>Nenhum evento no período</h4>
                    <p>
                        Assim que o carrinho começar a disparar recomendações, o
                        funil de conversão aparece aqui.
                    </p>
                    <Button link to="/recomendacoes/cadastro" style="primary">
                        Criar recomendação
                    </Button>
                </div>
            ) : (
                <>
                    <div className="recomendacoes__hero">
                        <div className="recomendacoes__hero-kpi">
                            <span className="recomendacoes__hero-valor">
                                {formatarTaxa(dados.global.headline)}
                            </span>
                            <span className="recomendacoes__hero-label">
                                Conversão / Vista
                            </span>
                            <span className="recomendacoes__hero-sub">
                                {dados.global.conversao.toLocaleString("pt-BR")}{" "}
                                conversões em{" "}
                                {dados.global.vista.toLocaleString("pt-BR")}{" "}
                                exibições
                            </span>
                        </div>
                        <div className="recomendacoes__hero-funil">
                            <FunilBar funil={dados.global} />
                        </div>
                    </div>

                    <div className="recomendacoes__resumo">
                        {dados.serie.length > 1 && (
                            <div className="recomendacoes__tendencia">
                                <h5 className="recomendacoes__mini-titulo">
                                    Tendência diária
                                </h5>
                                <SerieChart serie={dados.serie} height={170} />
                            </div>
                        )}

                        <DashboardTabela
                            titulo="Top regras"
                            vazio="Sem eventos por regra"
                            coluna="Regra"
                            linhas={topRegras.map((item) => ({
                                id: item.id,
                                rotulo: item.regra
                                    ? descreverGatilho(item.regra)
                                    : `Regra #${item.id}`,
                                to: `/recomendacoes/${item.id}`,
                                conversao: item.conversao,
                                headline: item.headline,
                            }))}
                        />
                    </div>
                </>
            )}
        </Card>
    );
};

type LinhaTabela = {
    id: number;
    rotulo: string;
    to?: string;
    conversao: number;
    headline: number | null;
};

const DashboardTabela = ({
    titulo,
    vazio,
    coluna,
    linhas,
}: {
    titulo: string;
    vazio: string;
    coluna: string;
    linhas: LinhaTabela[];
}) => (
    <div className="recomendacoes__mini">
        <h5 className="recomendacoes__mini-titulo">{titulo}</h5>
        {linhas.length === 0 ? (
            <p className="recomendacoes__mini-vazio">{vazio}</p>
        ) : (
            <table className="recomendacoes__mini-tabela">
                <thead>
                    <tr>
                        <th>{coluna}</th>
                        <th>Conversões</th>
                        <th>Conv./Vista</th>
                    </tr>
                </thead>
                <tbody>
                    {linhas.map((linha) => (
                        <tr key={linha.id}>
                            <td
                                className="recomendacoes__mini-rotulo"
                                title={linha.rotulo}
                            >
                                {linha.to ? (
                                    <Link to={linha.to}>{linha.rotulo}</Link>
                                ) : (
                                    linha.rotulo
                                )}
                            </td>
                            <td>{linha.conversao.toLocaleString("pt-BR")}</td>
                            <td>{formatarTaxa(linha.headline)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        )}
    </div>
);
