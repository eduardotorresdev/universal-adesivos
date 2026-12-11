import api from "@cms/api";
import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useHttp, useSession } from "@cms/hooks";
import { Button, Select, TextInput } from "@components";
import { yupResolver } from "@hookform/resolvers/yup";
import { useEffect, useState } from "react";
import { useForm } from "react-hook-form";
import {
    useLocation,
    useNavigate,
    useParams,
    useSearchParams,
} from "react-router-dom";
import { toast } from "react-toastify";
import * as yup from "yup";

type UsuarioData = {
    status_id: string;
    cargo_id: string;
    nome: string;
    email: string;
};

type Cargo = {
    id: number;
    name: string;
};

const schema = yup
    .object({
        cargo_id: yup.number().min(0).label("Cargo"),
        nome: yup.string().required().label("Nome"),
        email: yup.string().email().required().label("E-mail"),
    })
    .required();

export const UsuariosCadastro = () => {
    const { user, updateState } = useSession();
    const { id } = useParams();
    const location = useLocation();
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);
    const { data: cargos, loading: cargosLoading } = useHttp<Cargo>({
        url: "cargos",
        method: "get",
        auto: user?.id !== null,
    });

    const {
        register,
        handleSubmit,
        reset,
        formState: { errors },
    } = useForm<UsuarioData>({
        resolver: yupResolver(schema),
    });

    useEffect(() => {
        let mounted = true;

        async function getCategoria() {
            if (!id) return;

            try {
                const response = await api.get(`usuarios/${id}`);
                const usuario = response.data;

                if (mounted)
                    reset({
                        cargo_id: usuario.cargo_id,
                        nome: usuario.nome,
                        email: usuario.email,
                    });
            } catch (e) {
                console.log(e);
                toast.error("Houve um problema ao carregar o usuário");
            }
        }
        getCategoria();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: UsuarioData) => {
        setLoading(true);

        try {
            const response = await api({
                url: id ? `usuarios/${id}` : "usuarios",
                method: id ? "put" : "post",
                data,
            });
            toast.success(response.data.message, {
                autoClose: 10000,
            });

            const user = response.data.user;
            if (user) {
                updateState({ user });
            }

            navigate("/usuarios/listagem", {
                state: location.state,
            });
        } catch (e) {
            toast.error("Ocorreu um erro ao salvar o usuário");
            console.log(e);
        } finally {
            setLoading(false);
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/usuarios/listagem">
                    Usuários
                </BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Cadastro de usuário</h2>

            <form className="form" onSubmit={handleSubmit(onSubmit)}>
                <div className="form__group">
                    {user?.id != id && (
                        <Select
                            name="status_id"
                            label="Status"
                            register={register}
                        >
                            <option value="1">Ativo</option>
                            <option value="2">Inativo</option>
                        </Select>
                    )}
                    {user?.id != id && (
                        <Select
                            name="cargo_id"
                            label="Cargo"
                            register={register}
                        >
                            <option>
                                {cargosLoading ? "Carregando..." : "Selecionar"}
                            </option>
                            {cargos.map((cargo) => (
                                <option key={cargo.id} value={cargo.id}>
                                    {cargo.name}
                                </option>
                            ))}
                        </Select>
                    )}
                    <TextInput
                        name="nome"
                        className="form__field--40"
                        label="Nome"
                        register={register}
                        errorMessage={errors.nome?.message}
                    />
                    <TextInput
                        name="email"
                        label="E-mail"
                        register={register}
                        errorMessage={errors.email?.message}
                    />
                </div>

                <Button className="form__action" loading={loading}>
                    Salvar
                </Button>
            </form>
        </Content>
    );
};
