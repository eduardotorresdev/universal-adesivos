import axios, { AxiosError, AxiosResponse } from "axios";
import { ReactElement, useContext } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "react-toastify";
import { LoginContext } from "./contexts";
import { useSession } from "./hooks";

const api = axios.create({
    baseURL: import.meta.env.VITE_API_URL,
});

// Só com token: sem login, nada de "Bearer null" (o backend trata qualquer Bearer como autenticação por token).
const token = localStorage.getItem("@universal:token");
if (token) api.defaults.headers.common["Authorization"] = `Bearer ${token}`;

interface AxiosInterceptorProps {
    children: ReactElement;
}

export const AxiosInterceptor = ({ children }: AxiosInterceptorProps) => {
    const navigate = useNavigate();
    const { refresh } = useSession();
    const { setUser } = useContext(LoginContext);


    const resInterceptor = (response: AxiosResponse) => {
        return response;
    };

    const errInterceptor = async (error: AxiosError) => {
        const originalRequest = error.config;

        if (originalRequest.params?.not_retry)
            return Promise.reject(error);

        if (
            error?.response?.status === 401 &&
            error.config.url !== "logout"
        ) {
            const access_token = await refresh();
            if (access_token) {
                const auth = "Bearer " + access_token
                api.defaults.headers.common["Authorization"] = auth;
                localStorage.setItem("@universal:token", access_token);

                return api({
                    ...originalRequest,
                    headers: {
                        Authorization: auth
                    }
                });
            }

            navigate("/login");
            delete api.defaults.headers.common["Authorization"];
            localStorage.removeItem("@universal:token");
            localStorage.removeItem("@universal:user");
            setUser({
                isLogged: false,
                user: null,
                permissions: []
            });
            toast.error(
                "Você não está com uma sessão ativa. Por favor, faça o login"
            );
        }

        return Promise.reject(error);
    };

    api.interceptors.response.use(
        resInterceptor,
        errInterceptor
    );

    return children;
};

export default api;
