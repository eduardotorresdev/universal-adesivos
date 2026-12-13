import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";

export const UsuariosListagem = () => {
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>
                    Usuarios
                </BreadcrumbItem>
            </Breadcrumb>

            <Table
                url="usuarios/table"
                status
                editUrl={(id: number) => `usuarios/cadastro/${id}`}
                deleteUrl={(id: number) => `usuarios/${id}`}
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
