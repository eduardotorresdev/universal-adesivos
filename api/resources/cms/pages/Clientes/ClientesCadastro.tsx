import api from "@cms/api";
import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { useHttp } from "@cms/hooks";
import { Button, Select, TextInput } from "@components";
import { yupResolver } from "@hookform/resolvers/yup";
import { ComponentType, SyntheticEvent, useEffect, useState } from "react";
import { Controller, useForm } from "react-hook-form";
import { useLocation, useNavigate, useParams } from "react-router-dom";
import { toast } from "react-toastify";
import * as yup from "yup";
import InputMaskLib from "react-input-mask";
const InputMask = InputMaskLib as ComponentType<any>;
import { useCep } from "@cms/hooks";
import { formatCpfCnpj } from "@cms/utils/documento";
interface Estado {
    id: number;
    nome: string;
}

interface Cidade {
    id: number;
    nome: string;
}

type ClienteData = {
    tipo_pessoa: string;
    nome: string;
    contato: string;
    telefone: string;
    whatsapp: string;
    email: string;
    cpf_cnpj: string;
    rg_ie: string;
    cep: string;
    logradouro: string;
    numero: string;
    bairro: string;
    complemento: string;
    estado_id: number;
    cidade_id: number;
};

const schema = yup
    .object({
        nome: yup.string().required().label("Nome"),
        email: yup.string().email().required().label("E-mail"),
        cpf_cnpj: yup.string().required().label("CPF/CNPJ"),
        rg_ie: yup.string().nullable().label("RG/IE"),
        contato: yup.string().nullable().label("Contato"),
        telefone: yup.string().nullable().label("Telefone"),
        whatsapp: yup.string().nullable().label("WhatsApp"),
        cep: yup
            .string()
            .nullable()
            .test(
                "cep",
                "O CEP inserido é inválido",
                (value) => {
                    return value?.match(/^[0-9]{5}-[0-9]{3}$/) !== undefined
                },
            )
            .label("CEP"),
        logradouro: yup.string().required().label("Logradouro"),
        numero: yup.string().nullable().label("Número"),
        bairro: yup.string().required().label("Bairro"),
        complemento: yup.string().nullable().label("Número"),
        cidade_id: yup.number().min(0).label("Cidade"),
    })
    .required();

export const ClientesCadastro = () => {
    const { id } = useParams();
    const {
        register,
        control,
        handleSubmit,
        watch,
        getFieldState,
        reset,
        setValue,
        formState: { errors },
    } = useForm<ClienteData>({
        resolver: yupResolver(schema),
        defaultValues: {
            contato: "",
            telefone: "",
            whatsapp: "",
        }
    });
    const [estadoId, setEstadoId] = useState<number>(8);
    const [loading, setLoading] = useState(false);
    const { data: estados, loading: estadosLoading } = useHttp<Estado>({
        url: "estados",
        method: "get",
    });
    const { data: cidades, loading: cidadesLoading } = useHttp<Cidade>({
        url: `estados/${estadoId}/cidades`,
        method: "get",
    });
    const location = useLocation();
    const navigate = useNavigate();
    const { endereco } = useCep(`estados/${watch("cep")}/cidades`);

    useEffect(() => {
        if(!getFieldState('cep').isTouched) return

        setValue('logradouro', endereco?.logradouro || '')
        setValue('bairro', endereco?.bairro || '')
        setValue('cidade_id', endereco?.cidade_id || 0)
        setEstadoId(endereco?.estado_id || 0);
    }, [endereco]);

    useEffect(() => {
        let mounted = true;

        async function getUsuario() {
            if (!id) return;

            try {
                const response = await api.get(`clientes/${id}`);
                const cliente = response.data;

                if (mounted) {
                    reset({
                        tipo_pessoa: cliente.dados.tipo_pessoa,
                        nome: cliente.nome,
                        email: cliente.email,
                        cpf_cnpj: cliente.dados.cpf_cnpj,
                        rg_ie: cliente.dados.rg_ie,
                        contato: cliente.dados.contato,
                        telefone: cliente.dados.telefone,
                        whatsapp: cliente.dados.whatsapp,
                        // Autocadastro não tem endereço até o 1º pedido: só a cidade em `dados`.
                        cep: cliente.endereco?.cep,
                        logradouro: cliente.endereco?.logradouro,
                        numero: cliente.endereco?.numero,
                        bairro: cliente.endereco?.bairro,
                        complemento: cliente.endereco?.complemento,
                        cidade_id: cliente.endereco?.cidade_id ?? cliente.dados.cidade_id ?? 0,
                    });
                    setEstadoId(cliente.endereco?.cidade?.estado_id ?? cliente.dados.cidade?.estado_id ?? 0);
                }
            } catch (e) {
                console.log(e);
                toast.error("Houve um problema ao carregar o cliente");
            }
        }
        getUsuario();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: ClienteData) => {
        setLoading(true);

        try {
            console.log(data)
            const response = await api({
                url: id ? `clientes/${id}` : "clientes",
                method: id ? "put" : "post",
                data,
            });
            toast.success(response.data.message, {
                autoClose: 10000,
            });

            navigate("/clientes/listagem", {
                state: location.state,
            });
        } catch (e) {
            toast.error("Ocorreu um erro ao salvar o cliente");
            console.log(e);
        } finally {
            setLoading(false);
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/clientes/listagem">
                    Clientes
                </BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Cadastro de cliente</h2>

            <form className="form" onSubmit={handleSubmit(onSubmit)}>
                <h4 className="title">Dados básicos</h4>
                <div className="form__group">
                    <Select name="status_id" label="Status" register={register}>
                        <option value="1">Ativo</option>
                        <option value="2">Inativo</option>
                    </Select>
                    <Select
                        name="tipo_pessoa"
                        label="Tipo de pessoa"
                        register={register}
                    >
                        <option value="1">Física</option>
                        <option value="2">Jurídica</option>
                    </Select>
                    <TextInput
                        name="nome"
                        className="form__field--60"
                        label="Nome/Razão Social"
                        register={register}
                        errorMessage={errors.nome?.message}
                    />
                    <TextInput
                        name="email"
                        label="E-mail"
                        className="form__field--60"
                        register={register}
                        errorMessage={errors.email?.message}
                    />
                    <Controller
                        control={control}
                        name="cpf_cnpj"
                        render={({ field }) => (
                            <TextInput
                                {...field}
                                label="CPF/CNPJ"
                                value={field.value ?? ""}
                                onChange={(e) =>
                                    field.onChange(
                                        formatCpfCnpj(e.target.value)
                                    )
                                }
                                errorMessage={errors.cpf_cnpj?.message}
                            />
                        )}
                    />
                    <TextInput
                        name="rg_ie"
                        label="RG/Inscrição estadual"
                        register={register}
                        errorMessage={errors.rg_ie?.message}
                    />
                    <TextInput
                        name="contato"
                        label="Contato"
                        register={register}
                        className="form__field--100"
                        errorMessage={errors.contato?.message}
                    />
                    <Controller
                        control={control}
                        name="telefone"
                        render={({ field }) => {
                            return (
                                <InputMask
                                    maskChar={null}
                                    {...field}
                                    mask={
                                        field.value?.replace(
                                            new RegExp(/_/, "g"),
                                            "2"
                                        ).length > 14
                                            ? "(99) 99999-9999"
                                            : "(99) 9999-99999"
                                    }
                                >
                                    {(inputProps: any) => (
                                        <TextInput
                                            {...inputProps}
                                            label="Telefone"
                                            className="form__field--50"
                                            errorMessage={
                                                errors.telefone?.message
                                            }
                                        />
                                    )}
                                </InputMask>
                            );
                        }}
                    />
                    <Controller
                        control={control}
                        name="whatsapp"
                        render={({ field }) => {
                            return (
                                <InputMask
                                    maskChar={null}
                                    {...field}
                                    mask={
                                        field.value?.replace(
                                            new RegExp(/_/, "g"),
                                            "2"
                                        ).length > 14
                                            ? "(99) 99999-9999"
                                            : "(99) 9999-99999"
                                    }
                                >
                                    {(inputProps: any) => (
                                        <TextInput
                                            {...inputProps}
                                            label="Whatsapp"
                                            className="form__field--50"
                                            errorMessage={
                                                errors.whatsapp?.message
                                            }
                                        />
                                    )}
                                </InputMask>
                            );
                        }}
                    />
                </div>

                <h4 className="title">Endereço</h4>
                <div className="form__group">
                    <Controller
                        control={control}
                        name="cep"
                        render={({ field }) => {
                            return (
                                <InputMask
                                    maskChar={null}
                                    {...field}
                                    mask={"99999-999"}
                                >
                                    {(inputProps: any) => (
                                        <TextInput
                                            {...inputProps}
                                            label="CEP"
                                            className="form__field--15"
                                            errorMessage={errors.cep?.message}
                                        />
                                    )}
                                </InputMask>
                            );
                        }}
                    />
                    <TextInput
                        name="logradouro"
                        className="form__field--60"
                        label="Logradouro"
                        register={register}
                        errorMessage={errors.logradouro?.message}
                    />
                    <TextInput
                        name="numero"
                        label="Número"
                        className="form__field--15"
                        register={register}
                        errorMessage={errors.numero?.message}
                    />
                    <TextInput
                        name="bairro"
                        label="Bairro"
                        className="form__field--50"
                        register={register}
                        errorMessage={errors.bairro?.message}
                    />
                    <TextInput
                        name="complemento"
                        label="Complemento"
                        className="form__field--50"
                        register={register}
                        errorMessage={errors.complemento?.message}
                    />
                    <Select
                        name="estado_id"
                        className="form__field--50"
                        label="Estado"
                        onChange={(e: SyntheticEvent<HTMLSelectElement>) => {
                            const id = parseInt(
                                (e.target as HTMLInputElement).value
                            );
                            if (Number.isInteger(id) && id > 0) setEstadoId(id);
                        }}
                        value={estadoId}
                    >
                        <option value="0">
                            {estadosLoading ? "Carregando..." : "Selecionar"}
                        </option>
                        {estados.map((estado) => (
                            <option key={estado.id} value={estado.id}>
                                {estado.nome}
                            </option>
                        ))}
                    </Select>
                    <Controller
                        control={control}
                        name="cidade_id"
                        render={({ field }) => (
                            <Select
                                label="Cidade"
                                {...field}
                                className="form__field--50"
                                errorMessage={errors.cidade_id?.message}
                            >
                                <option value="1">
                                    {cidadesLoading
                                        ? "Carregando..."
                                        : "Selecionar"}
                                </option>
                                {cidades.map((cidade) => (
                                    <option key={cidade.id} value={cidade.id}>
                                        {cidade.nome}
                                    </option>
                                ))}
                            </Select>
                        )}
                    />
                </div>

                <Button className="form__action" loading={loading}>
                    Salvar
                </Button>
            </form>
        </Content>
    );
};
