import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useEffect, useState } from "react";
import { useParams } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faArrowRight } from "@fortawesome/free-solid-svg-icons";
import { Tag } from "@components";
import api from "@cms/api";
import { RecomendacoesDadosTab } from "./RecomendacoesDadosTab";
import { RecomendacoesMetricasTab } from "./RecomendacoesMetricasTab";
import { descreverGatilho, RecomendacaoRow } from "./recomendacaoRowHelpers";
import "./Recomendacoes.sass";

type Aba = "metricas" | "dados";

interface RecomendacoesInternaProps {
    defaultTab: Aba;
}

export const RecomendacoesInterna = ({
    defaultTab,
}: RecomendacoesInternaProps) => {
    const { id } = useParams();
    const [aba, setAba] = useState<Aba>(id ? defaultTab : "dados");
    const [regra, setRegra] = useState<RecomendacaoRow | null>(null);

    // Identidade da regra no cabeçalho do detalhe (qual gatilho → qual produto),
    // para quem chega via link do dashboard saber o que está olhando.
    useEffect(() => {
        if (!id) return;
        let mounted = true;
        api.get<RecomendacaoRow>(`recomendacoes/${id}`).then((response) => {
            if (mounted) setRegra(response.data);
        });
        return () => {
            mounted = false;
        };
    }, [id]);

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/recomendacoes/listagem">
                    Recomendações
                </BreadcrumbItem>
                <BreadcrumbItem>{id ? "Detalhe" : "Cadastro"}</BreadcrumbItem>
            </Breadcrumb>

            {id ? (
                <div className="recomendacoes__detalhe-header">
                    <h2 className="title">Recomendação</h2>
                    {regra && (
                        <div className="recomendacoes__detalhe-regra">
                            <span className="recomendacoes__detalhe-gatilho">
                                {descreverGatilho(regra)}
                            </span>
                            <FontAwesomeIcon icon={faArrowRight} />
                            <span className="recomendacoes__detalhe-produto">
                                {regra.produto_recomendado?.title ?? "—"}
                            </span>
                            <Tag style={regra.ativo ? "success" : "danger"}>
                                {regra.ativo ? "Ativa" : "Inativa"}
                            </Tag>
                        </div>
                    )}
                </div>
            ) : (
                <h2 className="title">Cadastro de recomendação</h2>
            )}

            {id && (
                <div className="recomendacoes__tabs">
                    <button
                        type="button"
                        className={`recomendacoes__tab ${
                            aba === "metricas"
                                ? "recomendacoes__tab--active"
                                : ""
                        }`}
                        onClick={() => setAba("metricas")}
                    >
                        Métricas
                    </button>
                    <button
                        type="button"
                        className={`recomendacoes__tab ${
                            aba === "dados" ? "recomendacoes__tab--active" : ""
                        }`}
                        onClick={() => setAba("dados")}
                    >
                        Dados
                    </button>
                </div>
            )}

            {id && aba === "metricas" ? (
                <RecomendacoesMetricasTab id={Number(id)} />
            ) : (
                <RecomendacoesDadosTab id={id} />
            )}
        </Content>
    );
};
