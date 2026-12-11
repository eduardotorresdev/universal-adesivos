import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";
import { Tag } from "@components";
import { parseISO, format } from "date-fns";

export const PedidosListagem = () => {
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>
                    Pedidos
                </BreadcrumbItem>
            </Breadcrumb>

            <Table
                url="pedidos/table"
                editUrl={(id: number) => `pedidos/cadastro/${id}`}
                deleteUrl={(id: number) => `pedidos/${id}`}
                columns={
                    [
                        {
                            Header: 'Status',
                            id: 'status',
                            maxWidth: 90,
                            disableSortBy: true,
                            Cell: function (cell: any) {
                                return (
                                    <Tag style={cell.row.original.status_class}>
                                        {cell.row.original.status_label}
                                    </Tag>
                                )
                            }
                        },
                        {
                            Header: 'Cliente',
                            id: 'cliente',
                            disableSortBy: true,
                            Cell: function (cell: any) {
                                return cell.row.original.nome_completo
                            }
                        },
                        {
                            Header: 'Data de criação',
                            accessor: 'created_at',
                            Cell: function (cell: any) {
                                return format(parseISO(cell.row.original.created_at), 'dd/MM/yyyy')
                            }
                        },
                        {
                            Header: 'Valor Total (R$)',
                            id: 'valor',
                            Cell: function (cell: any) {
                                return cell.row.original.valor.toLocaleString('pt-br', {minimumFractionDigits: 2})
                            }
                        },
                    ]
                } />
        </Content>
    );
};
