import { Button, Modal, ModalRef } from "@components";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faBan,
    faCheck,
    faChevronLeft,
    faChevronRight,
    faClockRotateLeft,
    faRotateLeft,
} from "@fortawesome/free-solid-svg-icons";
import { Fragment, useRef, useState } from "react";
import Swal from "sweetalert2";
import api from "@cms/api";
import { toast } from "react-toastify";
import {
    canAdvance,
    canRetreat,
    derivePipeline,
    formatEventStamp,
    nextStatus,
    PedidoStatusValue,
    PIPELINE,
    prevStatus,
    REACTIVATE_TARGET,
    StatusEvento,
} from "./statusPipeline";
import "./PedidosStatusCarrossel.sass";

const STATUS_LABELS: Record<PedidoStatusValue, string> = {
    confirmado: "Confirmado",
    em_separacao: "Em separação",
    separado: "Separado",
    entregue: "Entregue",
    cancelado: "Cancelado",
};

type Pedido = {
    id: number;
    status: PedidoStatusValue;
    status_label: string;
    status_class: "warning" | "success" | "info" | "danger";
    status_eventos: StatusEvento[];
};

type PedidosStatusCarrosselProps = {
    pedido: Pedido;
    onTransicionado: (pedido: Pedido) => void;
};

const confirmar = (title: string, confirmButtonText: string) =>
    Swal.fire({
        title,
        icon: "warning",
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText: "Não",
        cancelButtonColor: "#aaa",
    });

export const PedidosStatusCarrossel = ({ pedido, onTransicionado }: PedidosStatusCarrosselProps) => {
    const [loading, setLoading] = useState(false);
    const historicoRef = useRef<ModalRef>(null);
    const refYear = new Date().getFullYear();
    const view = derivePipeline(pedido.status, pedido.status_eventos ?? [], refYear);

    const transicionar = async (status: PedidoStatusValue) => {
        setLoading(true);

        try {
            const response = await api.post(`pedidos/${pedido.id}/transicoes`, { status });
            onTransicionado(response.data);
            toast.success("Status do pedido atualizado com sucesso");
        } catch (e) {
            console.log(e);
            toast.error("Ocorreu um erro ao atualizar o status do pedido");
        } finally {
            setLoading(false);
        }
    };

    const avancar = () => {
        const status = nextStatus(pedido.status);
        if (status) transicionar(status);
    };

    const retroceder = async () => {
        const status = prevStatus(pedido.status);
        if (!status) return;

        const result = await confirmar(
            `Voltar o status para "${STATUS_LABELS[status]}"?`,
            "Sim, voltar status"
        );
        if (result.isConfirmed) transicionar(status);
    };

    const reativar = async () => {
        const result = await confirmar(
            "Reativar este pedido? O status voltará para Confirmado.",
            "Sim, reativar pedido"
        );
        if (result.isConfirmed) transicionar(REACTIVATE_TARGET);
    };

    const cancelado = pedido.status === "cancelado";

    return (
        <div
            className={`status-carrossel ${cancelado ? "status-carrossel--cancelado" : ""}`}
            data-testid="status-carrossel"
            data-status={pedido.status}
        >
            {cancelado ? (
                <div className="status-carrossel__cancelado">
                    <span className="status-carrossel__cancelado-icon">
                        <FontAwesomeIcon icon={faBan} />
                    </span>
                    <div className="status-carrossel__cancelado-body">
                        <strong>Pedido cancelado</strong>
                    </div>
                    <Button
                        className="status-carrossel__reativar"
                        onClick={reativar}
                        loading={loading}
                    >
                        <FontAwesomeIcon icon={faRotateLeft} /> Reativar pedido
                    </Button>
                </div>
            ) : (
                <div className="status-carrossel__track">
                    {PIPELINE.map((step, i) => {
                        const state =
                            i < view.active || (i === view.active && view.delivered)
                                ? "done"
                                : i === view.active
                                ? "active"
                                : "todo";
                        return (
                            <Fragment key={step}>
                                <div
                                    className={`status-carrossel__node status-carrossel__node--${state}`}
                                    data-testid={`status-step-${step}`}
                                >
                                    <span className="status-carrossel__marker">
                                        {state === "done" ? (
                                            <FontAwesomeIcon icon={faCheck} />
                                        ) : (
                                            <span className="status-carrossel__dot" />
                                        )}
                                    </span>
                                    <span className="status-carrossel__node-label">
                                        {STATUS_LABELS[step]}
                                    </span>
                                    {view.times[i] && (
                                        <span className="status-carrossel__node-time">
                                            {view.times[i]}
                                        </span>
                                    )}
                                </div>
                                {i < PIPELINE.length - 1 && (
                                    <span
                                        className={`status-carrossel__connector ${
                                            i < view.active
                                                ? "status-carrossel__connector--filled"
                                                : ""
                                        }`}
                                    />
                                )}
                            </Fragment>
                        );
                    })}
                </div>
            )}

            <div className="status-carrossel__actions">
                <Button
                    style="default"
                    className="status-carrossel__historico-cta"
                    onClick={() => historicoRef.current?.toggle(true)}
                >
                    <FontAwesomeIcon icon={faClockRotateLeft} /> Histórico
                </Button>

                {!cancelado && (
                    <div className="status-carrossel__nav">
                        <button
                            type="button"
                            className="status-carrossel__arrow"
                            onClick={retroceder}
                            disabled={loading || !canRetreat(pedido.status)}
                            data-testid="carrossel-retroceder"
                        >
                            <FontAwesomeIcon icon={faChevronLeft} /> Voltar
                        </button>
                        <button
                            type="button"
                            className="status-carrossel__arrow status-carrossel__arrow--primary"
                            onClick={avancar}
                            disabled={loading || !canAdvance(pedido.status)}
                            data-testid="carrossel-avancar"
                        >
                            Avançar <FontAwesomeIcon icon={faChevronRight} />
                        </button>
                    </div>
                )}
            </div>

            <Modal ref={historicoRef}>
                <div className="status-carrossel__historico" data-testid="status-historico">
                    <h4>Histórico do pedido</h4>
                    <ul>
                        {(pedido.status_eventos ?? []).map((evento, i) => {
                            const tone = !evento.de
                                ? "start"
                                : evento.para === "cancelado"
                                ? "cancel"
                                : evento.de === "cancelado"
                                ? "reactivate"
                                : "forward";
                            return (
                                <li key={i} className={`status-carrossel__event status-carrossel__event--${tone}`}>
                                    <span className="status-carrossel__event-dot" />
                                    <div className="status-carrossel__event-body">
                                        <span className="status-carrossel__event-title">
                                            {evento.de ? STATUS_LABELS[evento.de] : "Criado"}{" "}
                                            <span className="status-carrossel__event-arrow">→</span>{" "}
                                            {STATUS_LABELS[evento.para]}
                                        </span>
                                        <span className="status-carrossel__historico-meta">
                                            {formatEventStamp(evento.created_at, refYear)} · por{" "}
                                            {evento.autor?.nome ?? "Sistema"}
                                        </span>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            </Modal>
        </div>
    );
};

export const PedidosStatusCarrosselSkeleton = () => (
    <div
        className="status-carrossel status-carrossel--skeleton"
        data-testid="status-carrossel-skeleton"
    >
        <div className="status-carrossel__track">
            {[0, 1, 2, 3].map((i) => (
                <Fragment key={i}>
                    <div className="status-carrossel__node">
                        <span className="status-carrossel__skel status-carrossel__skel--circle" />
                        <span className="status-carrossel__skel status-carrossel__skel--label" />
                    </div>
                    {i < 3 && <span className="status-carrossel__connector" />}
                </Fragment>
            ))}
        </div>

        <div className="status-carrossel__actions">
            <span className="status-carrossel__skel status-carrossel__skel--cta" />
            <div className="status-carrossel__nav">
                <span className="status-carrossel__skel status-carrossel__skel--btn" />
                <span className="status-carrossel__skel status-carrossel__skel--btn" />
            </div>
        </div>
    </div>
);
