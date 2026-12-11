import { Content } from "@cms/components";
import { useSession } from "@cms/hooks";
import { RecomendacoesDashboard } from "@cms/pages/Recomendacoes/RecomendacoesDashboard";

export const Home = () => {
    const { hasPermission } = useSession();

    return (
        <Content>
            <div className="dashboard">
                {hasPermission(["view recomendacoes"]) && (
                    <RecomendacoesDashboard />
                )}
            </div>
        </Content>
    );
};