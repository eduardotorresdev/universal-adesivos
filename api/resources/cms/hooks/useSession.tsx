import api from "@cms/api";
import { LoginContext, LoginState, LoginUser } from "@cms/contexts";
import { useEffect, useState } from "react";
import { useContext } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { useMounted } from "./useMouted";
import { toast } from "react-toastify";
import { addHours, compareAsc } from "date-fns";

interface useSessionLogin {
    email: string;
    senha: string;
    lembrar_senha: boolean;
}

interface useSessionRecover {
    email: string;
}

interface useSessionUpdate {
    token: string;
    senha: string;
    senha_confirmation: string;
}

interface useSessionLoginResponse {
    user: LoginUser;
    token: string;
    refresh_token: string;
    permissions: Array<{ [name: string]: string }>;
}

export function useSession() {
    const isMounted = useMounted();
    const navigate = useNavigate();
    const location = useLocation();
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const { isLogged, user, setUser, permissions } = useContext(LoginContext);
    type ObjectKey = keyof typeof permissions;

    useEffect(() => {
        const expiration = localStorage.getItem("@universal:expiration");

        if(!expiration) return;

        const expirationDate = new Date(expiration);
        const now = new Date();

        if(compareAsc(now, expirationDate) === 1) {
            logout(true);
            toast.warn("A sua sessão expirou, é necessário entrar novamente");
        }
    });

    const login = async ({ email, senha, lembrar_senha }: useSessionLogin) => {
        try {
            setLoading(true);
            const response = await api.post<useSessionLoginResponse>("login", {
                email,
                senha,
                lembrar_senha,
            });

            if (!isMounted()) return;

            setUser({
                isLogged: true,
                user: response.data.user,
                permissions: response.data.permissions,
            });
            localStorage.setItem(
                "@universal:refresh_token",
                response.data.refresh_token
            );
            localStorage.setItem("@universal:token", response.data.token);
            localStorage.setItem(
                "@universal:user",
                JSON.stringify({
                    isLogged: true,
                    user: response.data.user,
                    permissions: response.data.permissions,
                })
            );
            localStorage.setItem(
                "@universal:expiration",
                addHours(new Date(), 2).toString()
            );
            api.defaults.headers.common[
                "Authorization"
            ] = `Bearer ${response.data.token}`;

            navigate(
                (location.state as { previous?: string })?.previous || "/"
            );
            toast.success("Sessão iniciada com sucesso");
        } catch (e: any) {
            if (isMounted()) {
                setError(e.response.data.message);
                toast.error(e.response.data.message);
            }
        } finally {
            if (isMounted()) setLoading(false);
        }
    };

    const refresh = async () => {
        try {
            const refreshToken = localStorage.getItem(
                "@universal:refresh_token"
            );
            if (!refreshToken) return null;

            const response = await api.post("refresh", undefined, {
                headers: {
                    Authorization: `Bearer ${refreshToken}`,
                },
                params: {
                    not_retry: true,
                },
            });
            localStorage.setItem(
                "@universal:expiration",
                addHours(new Date(), 2).toString()
            );
            return response.data.token;
        } catch (e: any) {
            console.error(e.response.data.message);
            return null;
        }
    };

    const logout = async (local: boolean = false) => {
        try {
            setLoading(true);
            if(!local) await api.post("logout");
        } catch (e: any) {
            console.error(e.response.data.message);
        } finally {
            navigate("/login");
            setUser({
                isLogged: false,
                user: null,
                permissions: [],
            });
            delete api.defaults.headers.common["Authorization"];
            localStorage.removeItem("@universal:token");
            localStorage.removeItem("@universal:expiration");
            localStorage.removeItem("@universal:user");
            if(!local) toast.success("Sessão encerrada com sucesso");
        }
    };

    const atualizarSenha = async ({
        token,
        senha,
        senha_confirmation,
    }: useSessionUpdate) => {
        try {
            setLoading(true);
            const response = await api.patch(`usuarios/senhas`, {
                token,
                senha,
                senha_confirmation,
            });
            toast.success(response.data.message);

            if (!isMounted()) return;
        } catch (e: any) {
            if (isMounted()) {
                setError(e.response.data.message);
                toast.error(e.response.data.message);
            }
        } finally {
            if (isMounted()) setLoading(false);
        }
    };

    const recuperarSenha = async ({ email }: useSessionRecover) => {
        try {
            setLoading(true);
            const response = await api.post("usuarios/senhas/recuperar", {
                email,
            });

            toast.success(response.data.message);
            if (!isMounted()) return;
        } catch (e: any) {
            if (isMounted()) {
                setError(e.response.data.message);
                toast.error(e.response.data.message);
            }
        } finally {
            if (isMounted()) setLoading(false);
        }
    };

    const hasPermission = (checkPermissions: string[]) => {
        return (
            checkPermissions.find(
                (permission) => permissions[permission as ObjectKey]
            ) !== undefined
        );
    };

    const updateState = (newUser: Partial<LoginState>) => {
        setUser((user) => {
            const userUpdated = { ...user, ...newUser };

            localStorage.setItem(
                "@universal:user",
                JSON.stringify(userUpdated)
            );
            return userUpdated;
        });
    };

    return {
        loading,
        isLogged,
        user,
        setUser,
        hasPermission,
        updateState,
        error,
        permissions,
        login,
        refresh,
        logout,
        recuperarSenha,
        atualizarSenha,
    };
}
