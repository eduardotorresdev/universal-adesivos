import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";

export const CategoriasListagem = () => {
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>
                    Categorias
                </BreadcrumbItem>
            </Breadcrumb>

            <Table
                url="categorias/table"
                status
                editUrl={(id: number) => `categorias/cadastro/${id}`}
                deleteUrl={(id: number) => `categorias/${id}`}
                columns={
                    [
                        {
                            Header: 'Título',
                            accessor: 'title'
                        },
                        {
                            Header: 'Categoria pai',
                            accessor: 'parent.title'
                        },
                    ]
                } />
        </Content>
    );
};
