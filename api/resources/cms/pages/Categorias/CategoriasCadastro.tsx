import { Content, Uploader } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { Button, Select, TextInput } from "@components";
import { useEffect, useState } from "react";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm } from "react-hook-form";
import * as yup from "yup";
import api from "@cms/api";
import { toast } from "react-toastify";
import { useLocation, useNavigate, useParams } from "react-router-dom";
import { useHttp } from "@cms/hooks";

type CategoriaData = {
    status_id: string;
    foto_id: number;
    foto_url: string;
    title: string;
    destaque: boolean;
    parent_id: string;
    ordem: number;
};

type CategoriaOpcao = { id: number; title: string; parent_id: number | null };

const schema = yup
    .object({
        title: yup.string().required().label("Título"),
    })
    .required();

export const CategoriasCadastro = () => {
    const { id } = useParams();
    const location = useLocation();
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);
    const [paiInicial, setPaiInicial] = useState("");
    const { data: categorias } = useHttp<CategoriaOpcao>({
        url: "categorias/cadastros",
        method: "get",
    });
    // Só categorias de 1º nível podem ser pai (no máximo 2 níveis).
    const pais = (categorias || []).filter(
        (c) => c.parent_id === null && String(c.id) !== id
    );
    const {
        register,
        handleSubmit,
        watch,
        setValue,
        reset,
        formState: { errors },
    } = useForm<CategoriaData>({
        resolver: yupResolver(schema),
    });

    useEffect(() => {
        let mounted = true;

        async function getCategoria() {
            if (!id) return;

            try {
                const response = await api.get(`categorias/${id}`);
                const categoria = response.data;

                if (mounted) {
                    setPaiInicial(categoria.parent_id ? String(categoria.parent_id) : "");
                    reset({
                        status_id: categoria.status_id,
                        title: categoria.title,
                        destaque: categoria.destaque,
                        parent_id: categoria.parent_id ? String(categoria.parent_id) : "",
                        ordem: categoria.ordem ?? 0,
                        foto_id: categoria.foto?.id || 0,
                        foto_url: categoria.foto?.url || null,
                    });
                }
            } catch (e) {
                console.log(e);
                toast.error("Houve um problema ao carregar a categoria");
            }
        }
        getCategoria();

        return () => {
            mounted = false;
        };
    }, [id]);

    // As opções do pai chegam depois do reset; reaplica o valor para o select não perdê-lo.
    useEffect(() => {
        setValue("parent_id", paiInicial);
    }, [paiInicial, pais.length]);

    const onSubmit = async (form: CategoriaData) => {
        setLoading(true);
        const data = { ...form, parent_id: form.parent_id || null };

        try {
            const response = id
                ? await api.put(`categorias/${id}`, data)
                : await api.post("categorias", data);
            toast.success(response.data.message, {
                autoClose: 5000,
            });

            navigate("/categorias/listagem", {
                state: location.state,
            });
        } catch (e) {
            toast.error("Ocorreu um erro ao salvar a categoria");
            console.log(e);
        } finally {
            setLoading(false);
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/categorias/listagem">
                    Categorias
                </BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Cadastro de categoria</h2>

            <form className="form" onSubmit={handleSubmit(onSubmit)}>
                <Uploader
                    name="foto_id"
                    id={watch("foto_id")}
                    imageUrl={watch("foto_url")}
                    register={register}
                    maxWidth={180}
                    aspectRatio={18 / 17}
                    setValue={setValue}
                    errorMessage={errors.foto_id?.message}
                    options={{
                        width: 180,
                        height: 170,
                        namespace: "categorias",
                        style: "fit",
                    }}
                >
                    <ul>
                        <li>
                            Resolução recomendada: <code>360x340px</code>
                        </li>
                        <li>
                            Formatos aceitos: <code>.jpg</code>,{" "}
                            <code>.png</code>, <code>.webp</code>
                        </li>
                        <li>
                            Tamanho máximo: <code>5 MB</code>
                        </li>
                    </ul>
                </Uploader>
                <div className="form__group">
                    <Select name="status_id" label="Status" register={register}>
                        <option value="1">Ativo</option>
                        <option value="2">Inativo</option>
                    </Select>
                    <TextInput
                        register={register}
                        name="title"
                        className="form__field--4"
                        label="Título"
                        errorMessage={errors.title?.message}
                    />
                </div>
                <div className="form__group">
                    <Select
                        name="parent_id"
                        label="Categoria pai"
                        register={register}
                    >
                        <option value="">Nenhuma (1º nível: vira botão da barra do app)</option>
                        {pais.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.title}
                            </option>
                        ))}
                    </Select>
                    <TextInput
                        register={register}
                        name="ordem"
                        type="number"
                        label="Ordem"
                    />
                </div>

                <Button className="form__action" loading={loading}>
                    Salvar
                </Button>
            </form>
        </Content>
    );
};
