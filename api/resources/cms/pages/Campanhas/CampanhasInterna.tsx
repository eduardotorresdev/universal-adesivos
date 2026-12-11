import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useCallback, useEffect, useState } from "react";
import { useParams } from "react-router-dom";
import { Tag } from "@components";
import api from "@cms/api";
import { CampanhasDadosTab } from "./CampanhasDadosTab";
import { CampanhaRow } from "./campanhaHelpers";
import "./Campanhas.sass";

// Shell da campanha (#131). Rascunho apenas: por ora só há a aba "Dados".
// TODO(#136): abas de métricas (funil, custo, ROI) entram com o envio/dry-run.
export const CampanhasInterna = () => {
    const { id } = useParams();
    const [campanha, setCampanha] = useState<CampanhaRow | null>(null);

    const carregarCampanha = useCallback(() => {
        if (!id) return;
        api.get<CampanhaRow>(`campanhas/${id}`).then((response) => {
            setCampanha(response.data);
        });
    }, [id]);

    useEffect(() => {
        carregarCampanha();
    }, [carregarCampanha]);

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/campanhas/listagem">
                    Campanhas
                </BreadcrumbItem>
                <BreadcrumbItem>
                    {id ? campanha?.titulo ?? "Campanha" : "Cadastro"}
                </BreadcrumbItem>
            </Breadcrumb>

            {id ? (
                <div className="campanhas__detalhe-header">
                    <h2 className="title">
                        {campanha ? campanha.titulo : "Campanha"}
                    </h2>
                    <Tag style="warning">Rascunho</Tag>
                </div>
            ) : (
                <h2 className="title">Cadastro de campanha</h2>
            )}

            <CampanhasDadosTab id={id} onSaved={carregarCampanha} />
        </Content>
    );
};
