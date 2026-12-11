import { useRef, useState } from "react";
import { toast } from "react-toastify";
import { Button, Card } from "@components";
import Table from "@cms/components/Table/Table";
import api from "@cms/api";
import {
    ClienteAutocomplete,
} from "@cms/components/ClientePicker/ClienteAutocomplete";
import { ClienteOpcao } from "@cms/components/ClientePicker/clientePicker";

interface SegmentosClientesTabProps {
    segmentoId: string;
}

// Roster de Clientes do Segmento (ADR 0015): busca + adiciona um Cliente por
// vez; a listagem reaproveita o Table padrão do CMS contra o sub-recurso
// paginado `segmentos/{id}/clientes`, com remoção linha a linha.
export const SegmentosClientesTab = ({
    segmentoId,
}: SegmentosClientesTabProps) => {
    const tableRef = useRef<{ update: () => void }>(null);
    const [clienteSelecionado, setClienteSelecionado] =
        useState<ClienteOpcao | null>(null);
    const [adicionando, setAdicionando] = useState(false);

    const adicionarCliente = async () => {
        if (!clienteSelecionado) return;

        setAdicionando(true);
        try {
            const response = await api.post(
                `segmentos/${segmentoId}/clientes`,
                { cliente_id: clienteSelecionado.id }
            );
            toast.success(response.data.message);
            setClienteSelecionado(null);
            tableRef.current?.update();
        } catch (e: any) {
            // 422: o usuário selecionado não é Cliente (tipo_id=2) — o
            // roster só admite Cliente (ADR 0015).
            toast.error(
                e.response?.data?.message ||
                    "Ocorreu um erro ao adicionar o cliente ao segmento"
            );
        } finally {
            setAdicionando(false);
        }
    };

    return (
        <Card
            span="full"
            title="Clientes do segmento"
            subtitle="Quem está neste segmento enxerga os produtos exclusivos vinculados a ele."
        >
            <div className="segmentos__roster-busca">
                <ClienteAutocomplete
                    label="Adicionar cliente"
                    value={clienteSelecionado}
                    onSelect={setClienteSelecionado}
                    onClear={() => setClienteSelecionado(null)}
                />
                <Button
                    type="button"
                    style="primary"
                    disabled={!clienteSelecionado}
                    loading={adicionando}
                    onClick={adicionarCliente}
                >
                    Adicionar ao segmento
                </Button>
            </div>

            <Table
                ref={tableRef}
                url={`segmentos/${segmentoId}/clientes`}
                id={false}
                deleteUrl={(clienteId: number) =>
                    `segmentos/${segmentoId}/clientes/${clienteId}`
                }
                onRemove={() => toast.success("Cliente removido do segmento")}
                columns={[
                    { Header: "Nome", accessor: "nome" },
                    { Header: "E-mail", accessor: "email" },
                ]}
                emptyState="Nenhum cliente neste segmento ainda."
            />
        </Card>
    );
};
