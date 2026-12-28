import { Button, Card } from "@components";
import api from "@cms/api";
import { toast } from "react-toastify";
import Swal from "sweetalert2";
import {
    AVISO_NAO_SALVO,
    CampanhaRow,
    aparelhos,
    avisoDeCanal,
    confirmacaoDeEnvio,
    descreverEnvio,
    formatarInstante,
    podeEnviar,
    resultadoDoTeste,
    statusCampanha,
} from "./campanhaHelpers";

const mensagemDaApi = (e: any, padrao: string): string => e?.response?.data?.message ?? padrao;

/** Envio da campanha pelo canal "notificações no app" (#102): teste, envio e resultado. */
export const CampanhaEnvio = ({
    campanha,
    editado = false,
    onEnviada,
}: {
    campanha: CampanhaRow;
    // Há edição não salva no form: o envio (e o teste) mandam a versão salva.
    editado?: boolean;
    onEnviada: () => void;
}) => {
    const aviso = avisoDeCanal(campanha.canais);

    const enviarTeste = () =>
        Swal.fire({
            title: "Enviar teste",
            text: "A notificação vai só para os aparelhos onde este cliente entrou no app e ligou “Ofertas por notificação”. A campanha continua em rascunho.",
            input: "email",
            inputLabel: "E-mail do cliente no app",
            inputPlaceholder: "nome@exemplo.com",
            validationMessage: "Informe um e-mail válido.",
            showCancelButton: true,
            reverseButtons: true,
            buttonsStyling: false,
            customClass: {
                actions: "campanhas__swal-acoes",
                confirmButton: "button button--primary",
                cancelButton: "button button--default",
            },
            confirmButtonText: "Enviar teste",
            cancelButtonText: "Cancelar",
            showLoaderOnConfirm: true,
            preConfirm: async (email: string) => {
                try {
                    return (await api.post(`campanhas/${campanha.id}/testes`, { email })).data;
                } catch (e) {
                    Swal.showValidationMessage(mensagemDaApi(e, "Não foi possível enviar o teste."));
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then((r) => r.isConfirmed && toast.success(resultadoDoTeste(r.value)));

    const enviarCampanha = async () => {
        let total: number;
        try {
            total = (await api.get(`campanhas/${campanha.id}/destinatarios`)).data.total;
        } catch (e) {
            toast.error(mensagemDaApi(e, "Não foi possível contar os aparelhos."));
            return;
        }

        const r = await Swal.fire({
            ...confirmacaoDeEnvio(campanha.titulo, total, editado),
            preConfirm: async () => {
                try {
                    return (await api.post(`campanhas/${campanha.id}/envios`)).data;
                } catch (e) {
                    Swal.showValidationMessage(mensagemDaApi(e, "Não foi possível enviar a campanha."));
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        });

        if (r.isConfirmed) {
            toast.success(`Envio para ${aparelhos(r.value.total)} começa em até 1 minuto.`);
            onEnviada();
        }
    };

    return (
        <Card span="full" title="Envio">
            {campanha.status === "rascunho" ? (
                <div className="campanhas__envio">
                    {aviso && <p className="campanhas__nota">{aviso}</p>}
                    {editado && podeEnviar(campanha) && (
                        <p className="campanhas__nota campanhas__nota--alerta" role="status">
                            {AVISO_NAO_SALVO}
                        </p>
                    )}
                    {podeEnviar(campanha) && (
                        <div className="campanhas__envio-acoes">
                            <Button type="button" style="secondary" onClick={enviarTeste}>
                                Enviar teste
                            </Button>
                            <Button type="button" onClick={enviarCampanha}>
                                Enviar campanha
                            </Button>
                        </div>
                    )}
                </div>
            ) : (
                <dl className="campanhas__envio-resultado">
                    <div>
                        <dt>Status</dt>
                        <dd>{statusCampanha(campanha.status).rotulo}</dd>
                    </div>
                    <div>
                        <dt>Enviada em</dt>
                        <dd>{campanha.status === "enviando" ? "Em andamento…" : formatarInstante(campanha.enviada_em)}</dd>
                    </div>
                    {campanha.status !== "enviando" && (
                        <div>
                            <dt>Resultado (aceitos pelo serviço de notificações)</dt>
                            <dd>{descreverEnvio(campanha)}</dd>
                        </div>
                    )}
                </dl>
            )}
        </Card>
    );
};
