import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";

export const CargosListagem = () => {
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>
                    Cargos
                </BreadcrumbItem>
            </Breadcrumb>

            <Table
                url="cargos/table"
                editUrl={(id: number) => `cargos/cadastro/${id}`}
                deleteUrl={(id: number) => `cargos/${id}`}
                columns={
                    [
                        {
                            Header: 'Título',
                            accessor: 'name'
                        },
                    ]
                } />
        </Content>
    );
};
