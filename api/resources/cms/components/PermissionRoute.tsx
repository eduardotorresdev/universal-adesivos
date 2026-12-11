import { useSession } from "@cms/hooks";
import { ReactElement } from "react";
import { Navigate } from "react-router-dom";
import { toast } from "react-toastify";

interface PermissionRouteProps {
    Component: ReactElement;
    permissions?: string[];
}

const PermissionRoute = ({ Component, permissions }: PermissionRouteProps) => {
    const { hasPermission } = useSession();

    if (permissions && !hasPermission(permissions)) {
        toast.warn("Você não possui permissão para acessar essa página");
        return <Navigate to="/" replace />;
    }

    return Component
};

export default PermissionRoute;
