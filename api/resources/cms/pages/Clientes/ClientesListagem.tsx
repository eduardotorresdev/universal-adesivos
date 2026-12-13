import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";

export const ClientesListagem = () => {
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>
                    Clientes
                </BreadcrumbItem>
            </Breadcrumb>

            <Table
                url="clientes/table"
                status
                editUrl={(id: number) => `clientes/cadastro/${id}`}
                deleteUrl={(id: number) => `clientes/${id}`}
                deleteDialog={{
                    title: "Excluir este cliente?",
                    text: "A exclusão é permanente: os dados pessoais do cliente (cadastro, endereço, contas sociais, favoritos e carrinho) são apagados ou anonimizados e não podem ser recuperados. Os pedidos são mantidos, sem os dados pessoais. O cliente recebe a confirmação por e-mail.",
                    confirmButtonText: "Sim, excluir permanentemente",
                    successTitle: "Cliente excluído e dados pessoais anonimizados",
                }}
                columns={
                    [
                        {
                            Header: 'Nome',
                            accessor: 'nome'
                        },
                        {
                            Header: 'E-mail',
                            accessor: 'email',
                            truncar: true,
                        },
                    ]
                } />
        </Content>
    );
};
