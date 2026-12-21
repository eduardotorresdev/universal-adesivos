import { Content } from "@cms/components";
import { useSession } from "@cms/hooks";
import { RecomendacoesDashboard } from "@cms/pages/Recomendacoes/RecomendacoesDashboard";
import { usePendentes } from "@cms/pages/Clientes/pendentes";
import { Link } from "react-router-dom";

export const Home = () => {
    const { hasPermission } = useSession();
    const pendentes = usePendentes(hasPermission(["edit clientes"]));

    return (
        <Content>
            <div className="dashboard">
                {pendentes > 0 && (
                    <Link to="/clientes/aprovacoes" className="aprovacao__card">
                        <span>Cadastros aguardando aprovação</span>
                        <strong>{pendentes}</strong>
                        <em>Ver e aprovar →</em>
                    </Link>
                )}
                {hasPermission(["view recomendacoes"]) && (
                    <RecomendacoesDashboard />
                )}
            </div>
        </Content>
    );
};