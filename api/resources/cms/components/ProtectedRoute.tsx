import { useSession } from "@cms/hooks";
import { ReactNode } from "react";
import { Navigate, Outlet, useLocation, useNavigate } from "react-router-dom";
import { toast } from "react-toastify";

interface ProtectedRouteProps {
    children?: ReactNode
}

const ProtectedRoute = ({ children }: ProtectedRouteProps) => {
    const { isLogged } = useSession();
    const { pathname } = useLocation();

    if (!isLogged) {
        toast.warn("Você não possui uma sessão ativa");
        return <Navigate to="/login" replace state={{ previous: pathname }} />;
    }

    return <Outlet />;
};

export default ProtectedRoute;