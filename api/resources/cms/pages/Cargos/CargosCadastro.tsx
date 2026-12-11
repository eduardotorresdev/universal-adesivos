import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { Button, Checkbox, TextInput } from "@components";
import { useForm } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";
import { useHttp, useSession } from "@cms/hooks";
import api from "@cms/api";
import { toast } from "react-toastify";
import { useEffect, useState } from "react";
import { useLocation, useNavigate, useParams } from "react-router-dom";

type CargoData = {
    name: string;
    permissoes: Array<string | false>;
};

interface Permissao {
    name: string;
    label: string;
}

const schema = yup.object({
    name: yup.string().required().label("Nome"),
});

export const CargosCadastro = () => {
    const { id } = useParams();
    const location = useLocation();
    const navigate = useNavigate();
    const {
        register,
        handleSubmit,
        reset,
        formState: { errors },
    } = useForm<CargoData>({
        resolver: yupResolver(schema),
    });
    const { data: grupos, loading: gruposLoading } = useHttp<{
        [key: string]: Permissao[];
    }>({
        url: "permissoes",
        method: "get",
        defaultValue: {},
    });
    const [loading, setLoading] = useState(false);
    const { updateState } = useSession();

    useEffect(() => {
        let mounted = true;

        async function getCargos() {
            if (!id) return;

            try {
                const response = await api.get(`cargos/${id}`);
                const cargo = response.data;

                if (mounted)
                    reset({
                        name: cargo.name,
                        permissoes: cargo.allPermissions,
                    });
            } catch (e) {
                console.log(e);
                toast.error("Houve um problema ao carregar o cargo");
            }
        }
        getCargos();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: CargoData) => {
        setLoading(true);

        try {
            const response = await api({
                url: id ? `cargos/${id}` : "cargos",
                method: id ? "put" : "post",
                data: {
                    name: data.name,
                    permissions: data.permissoes.filter(
                        (permissao) => permissao !== false
                    ),
                },
            });

            toast.success(response.data.message);
            const permissoesAtualizadas = response.data.permissions;
            if (permissoesAtualizadas) {
                updateState({ permissions: permissoesAtualizadas });
            }
            navigate("/cargos/listagem", {
                state: location.state,
            });
        } catch (e) {
            console.log(e);
            toast.error("Ocorre um erro ao salvar o cargo");
        } finally {
            setLoading(false);
        }
    };
    let i = 0;
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/cargos/listagem">Cargos</BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Cadastro de cargos</h2>

            <form className="form" onSubmit={handleSubmit(onSubmit)}>
                <div className="form__group">
                    <TextInput
                        register={register}
                        name="name"
                        className="form__field--2"
                        label="Nome"
                        errorMessage={errors.name?.message}
                    />
                </div>
                {gruposLoading && "Carregando permissões"}
                {!gruposLoading && (
                    <>
                        <h4 className="title">Permissões</h4>
                        <div className="form__group">
                            {Object.entries(grupos).map(
                                ([key, permissoes]: any) => {
                                    return (
                                        <div
                                            key={key}
                                            className="form__group form__group--vertical"
                                        >
                                            <h5 className="title">{key}</h5>
                                            {permissoes.map(
                                                (permissao: any) => (
                                                    <Checkbox
                                                        key={permissao.id}
                                                        register={register}
                                                        name={`permissoes[${i++}]`}
                                                        value={permissao.name}
                                                    >
                                                        {permissao.label}
                                                    </Checkbox>
                                                )
                                            )}
                                        </div>
                                    );
                                }
                            )}
                        </div>
                    </>
                )}
                <Button className="form__action" loading={loading}>
                    Cadastrar
                </Button>
            </form>
        </Content>
    );
};
