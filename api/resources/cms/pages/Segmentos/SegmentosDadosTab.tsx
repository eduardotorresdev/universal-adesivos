import { Button, Card, Checkbox, TextInput } from "@components";
import { yupResolver } from "@hookform/resolvers/yup";
import { useForm } from "react-hook-form";
import { useEffect, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { toast } from "react-toastify";
import api from "@cms/api";
import { segmentoSchema, SegmentoFormData } from "./segmentoForm";

interface SegmentosDadosTabProps {
    id?: string;
}

export const SegmentosDadosTab = ({ id }: SegmentosDadosTabProps) => {
    const location = useLocation();
    const navigate = useNavigate();
    const [loading, setLoading] = useState(false);

    const {
        register,
        handleSubmit,
        reset,
        setError,
        formState: { errors },
    } = useForm<SegmentoFormData>({
        resolver: yupResolver(segmentoSchema) as any,
        defaultValues: {
            nome: "",
            ativo: true,
        },
    });

    useEffect(() => {
        let mounted = true;

        async function carregar() {
            if (!id) return;

            try {
                const response = await api.get(`segmentos/${id}`);
                const segmento = response.data;

                if (!mounted) return;

                reset({
                    nome: segmento.nome,
                    ativo: segmento.ativo,
                });
            } catch (e) {
                toast.error("Houve um problema ao carregar o segmento");
            }
        }

        carregar();

        return () => {
            mounted = false;
        };
    }, [id]);

    const onSubmit = async (data: SegmentoFormData) => {
        setLoading(true);

        try {
            const response = id
                ? await api.put(`segmentos/${id}`, data)
                : await api.post("segmentos", data);

            toast.success(response.data.message);

            // O roster e o vínculo de produtos são sub-recursos que exigem o
            // id do segmento (create não devolve o registro criado) — por
            // isso, tanto no create quanto no update, volta para a listagem;
            // o admin entra de novo em "editar" para gerir clientes/produtos.
            navigate("/segmentos/listagem", { state: location.state });
        } catch (e: any) {
            const apiErrors = e.response?.data?.errors;

            if (e.response?.status === 422 && apiErrors) {
                Object.entries(apiErrors).forEach(([field, messages]) => {
                    setError(field as keyof SegmentoFormData, {
                        message: (messages as string[])[0],
                    });
                });
            } else {
                toast.error("Ocorreu um erro ao salvar o segmento");
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <Card span="full" subtitle="Nome do segmento e se ele está disponível para conceder acesso a produtos exclusivos.">
            <form className="form form--flex" onSubmit={handleSubmit(onSubmit)}>
                <TextInput
                    name="nome"
                    label="Nome do segmento"
                    register={register}
                    placeholder="Ex.: Revendedores parceiros"
                    errorMessage={errors.nome?.message}
                />

                <Checkbox name="ativo" register={register} defaultChecked>
                    Segmento ativo
                </Checkbox>
                <small className="segmentos__form-hint-inline">
                    Segmentos inativos ocultam os produtos exclusivos deles de
                    todos, inclusive dos membros — sem apagar os vínculos.
                </small>

                <div className="segmentos__form-acoes">
                    <Button
                        type="button"
                        style="secondary"
                        onClick={() =>
                            navigate("/segmentos/listagem", {
                                state: location.state,
                            })
                        }
                    >
                        Cancelar
                    </Button>
                    <Button loading={loading}>
                        {id ? "Salvar alterações" : "Criar segmento"}
                    </Button>
                </div>
            </form>
        </Card>
    );
};
