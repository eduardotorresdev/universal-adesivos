import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useParams } from "react-router-dom";
import { BrindesDadosTab } from "./BrindesDadosTab";
import "./Brindes.sass";

// Wrapper de cadastro/edição. Sem abas — as métricas do brinde são #95, fora
// deste escopo; aqui só há o formulário de dados.
export const BrindesInterna = () => {
    const { id } = useParams();

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/brindes/listagem">
                    Brindes
                </BreadcrumbItem>
                <BreadcrumbItem>{id ? "Edição" : "Cadastro"}</BreadcrumbItem>
            </Breadcrumb>

            <h2 className="title">
                {id ? "Edição de brinde" : "Cadastro de brinde"}
            </h2>

            <BrindesDadosTab id={id} />
        </Content>
    );
};
