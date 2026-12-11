import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useParams } from "react-router-dom";
import { SegmentosDadosTab } from "./SegmentosDadosTab";
import { SegmentosClientesTab } from "./SegmentosClientesTab";
import { SegmentosProdutosTab } from "./SegmentosProdutosTab";
import "./Segmentos.sass";

// Wrapper de cadastro/edição. Roster de Clientes e vínculo de Produtos são
// sub-recursos que dependem do id do Segmento (ADR 0015) — só aparecem na
// edição; no cadastro só há o formulário de dados.
export const SegmentosInterna = () => {
    const { id } = useParams();

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/segmentos/listagem">
                    Segmentos
                </BreadcrumbItem>
                <BreadcrumbItem>{id ? "Edição" : "Cadastro"}</BreadcrumbItem>
            </Breadcrumb>

            <h2 className="title">
                {id ? "Edição de segmento" : "Cadastro de segmento"}
            </h2>

            <SegmentosDadosTab id={id} />

            {id && (
                <>
                    <SegmentosClientesTab segmentoId={id} />
                    <SegmentosProdutosTab segmentoId={id} />
                </>
            )}
        </Content>
    );
};
