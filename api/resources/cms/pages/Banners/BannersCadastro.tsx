import { Content, Uploader } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import { Button, Select, TextInput } from "@components";
import { useForm } from "react-hook-form";
import { yupResolver } from "@hookform/resolvers/yup";
import * as yup from "yup";
import { useEffect, useState } from "react";
import api from "@cms/api";
import { toast } from "react-toastify";
import { useLocation, useNavigate, useParams } from "react-router-dom";

type BannerData = {
    foto_id: number;
    foto_url: string | null;
    titulo: string;
    link: string;
};

const schema = yup.object({
    foto_id: yup
        .number()
        .test(
            "imagem",
            "É necessário selecionar uma imagem",
            (value) => (value || 0) > 0
        )
        .label("Imagem"),
    link: yup.string().nullable().label("Link"),
});

export const BannersCadastro = () => {
    const { id } = useParams();
    const location = useLocation();
    const navigate = useNavigate();
    const {
        register,
        handleSubmit,
        reset,
        watch,
        setValue,
        formState: { errors },
    } = useForm<BannerData>({
        resolver: yupResolver(schema),
        defaultValues: {
            foto_url: null,
        },
    });
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        let mounted = true;

        async function getBanner() {
            if (!id) return;

            try {
                const response = await api.get(`banners/${id}`);
                const banner = response.data;

                if (mounted)
                    reset({
                        foto_id: banner.foto.id,
                        foto_url: banner.foto.url,
                        link: banner.link,
                    });
            } catch (e: any) {
                console.log(e);
                toast.error("Houve um problema ao carregar o banner");
            }
        }
        getBanner();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: BannerData) => {
        try {
            setLoading(true);
            const response = await api({
                url: id ? `banners/${id}` : "banners",
                method: id ? "put" : "post",
                data,
            });
            toast.success(response.data.message);
            navigate("/banners/listagem", {
                state: location.state,
            });
        } catch (e: any) {
            console.log(e);
            toast.error(
                e.response.data?.message || "Ocorreu um erro ao salvar o banner"
            );
        } finally {
            setLoading(false);
        }
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem link="/banners/listagem">
                    Banners
                </BreadcrumbItem>
                <BreadcrumbItem>Cadastro</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Cadastro de banner</h2>

            <form className="form" onSubmit={handleSubmit(onSubmit)}>
                <Uploader
                    name="foto_id"
                    id={watch("foto_id")}
                    imageUrl={watch("foto_url")}
                    register={register}
                    aspectRatio={177 / 17}
                    setValue={setValue}
                    errorMessage={errors.foto_id?.message}
                    options={{
                        width: 885,
                        height: 85,
                        namespace: "banners",
                    }}
                >
                    <ul>
                        <li>
                            Resolução recomendada: <code>885x85px</code>
                        </li>
                        <li>
                            Formatos aceitos: <code>.jpg</code>,{" "}
                            <code>.png</code>, <code>.webp</code>,{" "}
                            <code>.avif</code>
                        </li>
                        <li>
                            Tamanho máximo: <code>5 MB</code>
                        </li>
                    </ul>
                </Uploader>
                <div className="form__group">
                    <Select register={register} name="status_id" label="Status">
                        <option value="1">Ativo</option>
                        <option value="2">Inativo</option>
                    </Select>
                    <TextInput
                        register={register}
                        name="link"
                        label="Link"
                        errorMessage={errors.link?.message}
                    />
                </div>

                <Button className="form__action" loading={loading}>
                    Salvar
                </Button>
            </form>
        </Content>
    );
};
