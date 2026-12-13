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
import { CampanhaEnvio } from "./CampanhaEnvio";
import { CampanhaRow, statusCampanha } from "./campanhaHelpers";
import "./Campanhas.sass";

// Shell da campanha (#131): dados + envio pelo canal "notificações no app" (#102).
export const CampanhasInterna = () => {
    const { id } = useParams();
    const [campanha, setCampanha] = useState<CampanhaRow | null>(null);
    const [editado, setEditado] = useState(false);

    const carregarCampanha = useCallback(() => {
        if (!id) return;
        api.get<CampanhaRow>(`campanhas/${id}`).then((response) => {
            setCampanha(response.data);
        });
    }, [id]);

    useEffect(() => {
        carregarCampanha();
    }, [carregarCampanha]);

    // O envio roda no schedule (a cada minuto): acompanha até sair de "enviando".
    useEffect(() => {
        if (campanha?.status !== "enviando") return;
        const timer = setInterval(carregarCampanha, 10000);
        return () => clearInterval(timer);
    }, [campanha?.status, carregarCampanha]);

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
                    {campanha && (
                        <Tag style={statusCampanha(campanha.status).estilo}>
                            {statusCampanha(campanha.status).rotulo}
                        </Tag>
                    )}
                </div>
            ) : (
                <h2 className="title">Cadastro de campanha</h2>
            )}

            {(campanha || !id) && (
                <CampanhasDadosTab
                    id={id}
                    onSaved={carregarCampanha}
                    somenteLeitura={!!campanha && campanha.status !== "rascunho"}
                    onEditadoChange={setEditado}
                />
            )}

            {campanha && (
                <CampanhaEnvio campanha={campanha} editado={editado} onEnviada={carregarCampanha} />
            )}
        </Content>
    );
};
