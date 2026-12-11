import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { ComponentType, useState } from "react";
import api from "@cms/api";
import { toast } from "react-toastify";
import { useNavigate } from "react-router-dom";
import { Button, Select, TextInput } from "@components";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm, Controller } from "react-hook-form";
import * as yup from "yup";
import { useHttp } from "@cms/hooks";
import ReactInputMaskLib from "react-input-mask";
const ReactInputMask = ReactInputMaskLib as ComponentType<any>;

type PedidoData = {
    status_id: string;
    usuario_id: string;
    usuario_nome: string;
    nome: string;
    telefone: string;
};

type Usuario = {
    id: number,
    nome: string
}

type Status = {
    id: number,
    title: string
}

const schema = yup
    .object({
        usuario_id: yup.number().nullable().label("Cliente"),
        nome: yup.string().nullable().label("Nome"),
        telefone: yup.string().nullable().label("Telefone"),
    })
    .required();

export const PedidosCadastro = () => {
    const { data: usuarios, loading: usuariosLoading } = useHttp<Usuario>({
        url: "usuarios",
        method: "get",
    });
    const { data: status } = useHttp<Status>({
        url: "status",
        method: "get",
    });
    const [loading, setLoading] = useState(false);
    const {
        register,
        handleSubmit,
        control,
        formState: { errors },
    } = useForm<PedidoData>({
        resolver: yupResolver(schema),
    });
    const navigate = useNavigate();

    const onSubmit = async (data: PedidoData) => {
        setLoading(true);

        try {
            const response = await api.post("pedidos/pre", data);
            toast.success("Pedido cadastrado com sucesso");
            navigate(`/pedidos/cadastro/${response.data.id}`);
        } catch (e) {
            toast.error("Ocorreu um erro ao salvar o pedido");
            console.log(e);
        } finally {
            setLoading(false);
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/pedidos/listagem">
                    Pedidos
                </BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Cadastro de pedido</h2>

            <form onSubmit={handleSubmit(onSubmit)} >
                <div className="form__group form__group--between">
                    <Select name="status_id" register={register} errorMessage={errors.status_id?.message} label="Status">
                        {
                            status.map(s => <option key={s.id} value={s.id}>{s.title}</option>)
                        }
                    </Select>
                    <Select name="usuario_id" register={register} errorMessage={errors.usuario_id?.message} label="Cliente">
                        <option>{usuariosLoading ? 'Carregando...' : 'Selecionar'}</option>
                        {
                            usuarios.map(usuario => <option key={usuario.id} value={usuario.id}>{usuario.nome}</option>)
                        }
                    </Select>
                    <TextInput
                        register={register}
                        name="nome"
                        label="Nome"
                        errorMessage={errors.nome?.message}
                    />
                    <Controller
                        control={control}
                        name="telefone"
                        render={({ field }) => {
                            return (
                                <ReactInputMask maskChar={null} {...field} mask={field.value?.replace(new RegExp(/_/, 'g'), '2').length > 14 ? '(99) 99999-9999' : '(99) 9999-99999'}>
                                    {(inputProps: any) => <TextInput {...inputProps} label="Telefone" errorMessage={errors.telefone?.message} />}
                                </ReactInputMask>
                            )
                        }}
                    />
                </div>
                <div className="form__group" style={{ justifyContent: 'flex-end' }}>
                    <Button styles={{ flex: 0 }} loading={loading}>Cadastrar</Button>
                </div>
            </form>
        </Content>
    );
};
