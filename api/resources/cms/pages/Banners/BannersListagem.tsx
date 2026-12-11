import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";

export const BannersListagem = () => {
    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>
                    Banners
                </BreadcrumbItem>
            </Breadcrumb>

            <Table
                url="banners/table"
                status
                editUrl={(id: number) => `banners/cadastro/${id}`}
                deleteUrl={(id: number) => `banners/${id}`}
                columns={
                    [
                        {
                            Header: 'Imagem',
                            accessor: 'foto.url',
                            Cell: function (cell: any) {
                                return <img width={150} src={cell.value} />
                            }
                        }
                    ]
                } />
        </Content>
    );
};
