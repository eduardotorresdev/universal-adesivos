import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useCallback, useEffect, useState } from "react";
import { useParams } from "react-router-dom";
import { Tag } from "@components";
import api from "@cms/api";
import { CuponsDadosTab } from "./CuponsDadosTab";
import { CuponsMetricasTab } from "./CuponsMetricasTab";
import { CupomRow } from "./cupomHelpers";
import "./Cupons.sass";

type Aba = "dados" | "metricas";

export const CuponsInterna = () => {
    const { id } = useParams();
    const [aba, setAba] = useState<Aba>("dados");
    const [cupom, setCupom] = useState<CupomRow | null>(null);

    const carregarCupom = useCallback(() => {
        if (!id) return;
        api.get<CupomRow>(`cupons/${id}`).then((response) => {
            setCupom(response.data);
        });
    }, [id]);

    useEffect(() => {
        carregarCupom();
    }, [carregarCupom]);

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/cupons/listagem">Cupons</BreadcrumbItem>
                <BreadcrumbItem>
                    {id ? cupom?.codigo ?? "Cupom" : "Cadastro"}
                </BreadcrumbItem>
            </Breadcrumb>

            {id ? (
                <div className="cupons__detalhe-header">
                    <h2 className="title">
                        {cupom ? `Cupom ${cupom.codigo}` : "Cupom"}
                    </h2>
                    {cupom && (
                        <div className="cupons__detalhe-cupom">
                            <Tag style={cupom.ativo ? "success" : "danger"}>
                                {cupom.ativo ? "Ativo" : "Inativo"}
                            </Tag>
                        </div>
                    )}
                </div>
            ) : (
                <h2 className="title">Cadastro de cupom</h2>
            )}

            {id && (
                <div className="cupons__tabs">
                    <button
                        type="button"
                        className={`cupons__tab ${
                            aba === "dados" ? "cupons__tab--active" : ""
                        }`}
                        onClick={() => setAba("dados")}
                    >
                        Dados
                    </button>
                    <button
                        type="button"
                        className={`cupons__tab ${
                            aba === "metricas" ? "cupons__tab--active" : ""
                        }`}
                        onClick={() => setAba("metricas")}
                    >
                        Métricas
                    </button>
                </div>
            )}

            {id && aba === "metricas" ? (
                <CuponsMetricasTab id={Number(id)} />
            ) : (
                <CuponsDadosTab id={id} onSaved={carregarCupom} />
            )}
        </Content>
    );
};
