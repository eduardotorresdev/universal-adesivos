import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";
import { useHttp } from "@cms/hooks";
import { Tag } from "@components";
import { Link } from "react-router-dom";
import { Categoria, opcoesDeCategoria } from "./produtoCategorias";
import "./Produtos.sass";

const NovoProduto = () => (
    <Link className="button button--primary" to="/produtos/cadastro">
        + Novo produto
    </Link>
);

export const ProdutosListagem = () => {
    const { data: categorias } = useHttp<Categoria>({
        url: "categorias/nos?grupo=tipo",
        method: "get",
    });

    const { data: segmentos } = useHttp<{ id: number; nome: string }>({
        url: "segmentos",
        method: "get",
    });

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Produtos</BreadcrumbItem>
            </Breadcrumb>

            <div className="produtos__topo">
                <div>
                    <h2 className="title">Produtos</h2>
                    <p className="produtos__dica">
                        Procure pelo nome ou pelo código. Toque em um produto
                        para mudar foto, preço ou cores.
                    </p>
                </div>
                <NovoProduto />
            </div>

            <div className="produtos__lista">
                <Table
                    url="produtos/table"
                    id={false}
                    actionLabels
                    searchPlaceholder="Procurar por nome ou código"
                    filterBy={[
                        {
                            name: "categoria",
                            param: "categoria_no",
                            placeholder: "Todas as categorias",
                            options: opcoesDeCategoria(categorias).map((c) => ({
                                id: c.id,
                                title: c.rotulo,
                            })),
                        },
                        {
                            name: "ativo",
                            param: "ativo",
                            placeholder: "Ativos e inativos",
                            options: [
                                { id: "true", title: "Só os ativos" },
                                { id: "false", title: "Só os inativos" },
                            ],
                        },
                        {
                            name: "exclusivo",
                            param: "exclusivo",
                            placeholder: "Abertos e exclusivos",
                            options: [
                                { id: "true", title: "Só os exclusivos" },
                                { id: "false", title: "Só os abertos" },
                            ],
                        },
                        {
                            name: "segmento",
                            param: "segmento",
                            placeholder: "Todos os grupos de clientes",
                            options: (segmentos ?? []).map((g) => ({
                                id: g.id,
                                title: g.nome,
                            })),
                        },
                    ]}
                    orderBy={{
                        column: "title",
                        dir: "asc",
                    }}
                    editUrl={(id: number) => `produtos/cadastro/${id}`}
                    deleteUrl={(id: number) => `produtos/${id}`}
                    deleteDialog={
                        ((produto: any) => ({
                            title: `Excluir "${produto.title}"?`,
                            text: "O produto sai da loja e desta lista. Se quiser só tirar da loja por um tempo, edite e marque como Inativo.",
                            confirmButtonText: "Sim, excluir",
                            successTitle: "Produto excluído",
                        }))
                    }
                    emptyState={
                        <div className="produtos__vazio">
                            <p>Você ainda não cadastrou nenhum produto.</p>
                            <NovoProduto />
                        </div>
                    }
                    emptySearchState={(busca: string) => (
                        <div className="produtos__vazio">
                            <p>
                                Nenhum produto encontrado
                                {busca ? ` para "${busca}"` : ""}. Confira se
                                digitou certo, tente só uma parte do nome ou
                                mude os filtros.
                            </p>
                        </div>
                    )}
                    columns={[
                        {
                            Header: "Produto",
                            accessor: "title",
                            width: 380,
                            Cell: function (cell: any) {
                                const produto = cell.row.original;
                                const foto = produto.fotos?.[0];
                                const inativo = produto.status_id === 2;

                                return (
                                    <Link
                                        className={`produtos__item ${
                                            inativo
                                                ? "produtos__item--inativo"
                                                : ""
                                        }`}
                                        to={`/produtos/cadastro/${produto.id}`}
                                        state={cell.state}
                                    >
                                        {foto ? (
                                            <img
                                                className="produtos__miniatura"
                                                src={foto.thumb_url || foto.url}
                                                alt=""
                                                loading="lazy"
                                            />
                                        ) : (
                                            <span className="produtos__miniatura produtos__miniatura--vazia">
                                                Sem foto
                                            </span>
                                        )}
                                        <span className="produtos__item-texto">
                                            <strong>{produto.title}</strong>
                                            <small>
                                                {produto.codigo
                                                    ? `Código ${produto.codigo}`
                                                    : "Sem código"}
                                            </small>
                                            <span className="produtos__marcas">
                                                <Tag
                                                    style={
                                                        inativo
                                                            ? "warning"
                                                            : "success"
                                                    }
                                                >
                                                    {inativo
                                                        ? "Inativo · fora da loja"
                                                        : "Ativo"}
                                                </Tag>
                                                {produto.exclusivo && (
                                                    <Tag style="info">
                                                        Exclusivo
                                                    </Tag>
                                                )}
                                            </span>
                                        </span>
                                    </Link>
                                );
                            },
                        },
                        {
                            Header: "Categoria",
                            accessor: "categoria.title",
                            width: 140,
                        },
                        {
                            Header: "Preço",
                            accessor: "quantidade.price",
                            width: 90,
                            Cell: function (cell: any) {
                                const quantidade = cell.row.original.quantidade;

                                return quantidade ? (
                                    `R$ ${Number(
                                        quantidade.price
                                    ).toLocaleString("pt-br", {
                                        minimumFractionDigits: 2,
                                    })}`
                                ) : (
                                    <Tag style="warning">Sem preço</Tag>
                                );
                            },
                        },
                    ]}
                />
            </div>
        </Content>
    );
};
