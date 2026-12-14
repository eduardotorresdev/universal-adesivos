import api from "@cms/api";
import { Content } from "@cms/components";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import Table from "@cms/components/Table/Table";
import { useHttp } from "@cms/hooks";
import { Tag } from "@components";
import { useRef, useState } from "react";
import { Link } from "react-router-dom";
import Swal from "sweetalert2";
import { caminho } from "../Categorias/arvore";
import { Categoria, opcoesDeCategoria } from "./produtoCategorias";
import { AcoesEmMassa } from "./AcoesEmMassa";
import { AlterarPreco } from "./AlterarPreco";
import { descreverFiltros } from "./precoEmMassa";
import {
    alternar,
    alternarPagina,
    confirmacaoEmMassa,
    corpo,
    filtrosDaListagem,
    marcado,
    paginaInteira,
    quantos,
    Selecao,
    vazia,
} from "./selecaoEmMassa";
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
    // A Table memoiza as colunas no 1º render: a célula lê a árvore daqui, já carregada.
    const nos = useRef(categorias);
    nos.current = categorias;

    const { data: segmentos } = useHttp<{ id: number; nome: string }>({
        url: "segmentos",
        method: "get",
    });

    // Seleção em massa (#97). As células leem pelo ref (a Table memoiza as colunas no 1º render).
    const tabela = useRef<any>(null);
    const [selecao, setSelecao] = useState<Selecao>(vazia);
    const [pagina, setPagina] = useState({ ids: [] as number[], total: 0, filtros: {} as Record<string, unknown> });
    const estado = useRef({ selecao, pagina });
    estado.current = { selecao, pagina };
    const chaveDosFiltros = useRef("");
    const [alterandoPreco, setAlterandoPreco] = useState(false);

    const aoCarregar = ({ records, totalItems, params }: any) => {
        const filtros = filtrosDaListagem(params);
        const chave = JSON.stringify(filtros);
        // Outra busca/filtro = outro conjunto: a seleção anterior não vale mais.
        if (chave !== chaveDosFiltros.current) {
            chaveDosFiltros.current = chave;
            setSelecao(vazia);
        }
        setPagina({ ids: records.map((r: any) => r.id), total: totalItems, filtros });
    };

    const aplicar = (ativar: boolean) => {
        const n = quantos(selecao, pagina.total);
        const acao = ativar ? "ativar" : "desativar";
        // "Todos" sem busca nem filtro = o catálogo inteiro: o título deixa isso explícito.
        const catalogoInteiro = selecao.todosDoFiltro && Object.keys(pagina.filtros).length === 0;
        Swal.fire({
            ...confirmacaoEmMassa(ativar, n, catalogoInteiro),
            preConfirm: async () => {
                try {
                    const resposta = await api.post(
                        `produtos/${ativar ? "ativacoes" : "desativacoes"}`,
                        corpo(selecao, pagina.filtros)
                    );
                    return resposta.data;
                } catch (error: any) {
                    Swal.showValidationMessage(
                        `Não foi possível ${acao}: ${error.response?.data?.message ?? "tente de novo"}`
                    );
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then((resultado) => {
            if (!resultado.isConfirmed || !resultado.value) return;
            Swal.fire(resultado.value.message, "", "success");
            setSelecao(vazia);
            tabela.current?.update();
        });
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Produtos</BreadcrumbItem>
            </Breadcrumb>

            <div className="produtos__topo">
                <h2 className="title">Produtos</h2>
                <NovoProduto />
            </div>

            <AcoesEmMassa
                selecionados={quantos(selecao, pagina.total)}
                totalDoFiltro={pagina.total}
                todosDoFiltro={selecao.todosDoFiltro}
                onSelecionarTodos={() => setSelecao({ ids: [], todosDoFiltro: true })}
                onAtivar={() => aplicar(true)}
                onDesativar={() => aplicar(false)}
                onAlterarPreco={() => setAlterandoPreco(true)}
                onLimpar={() => setSelecao(vazia)}
            />

            {alterandoPreco && (
                <AlterarPreco
                    selecao={corpo(selecao, pagina.filtros)}
                    todosDoFiltro={selecao.todosDoFiltro}
                    filtros={descreverFiltros(pagina.filtros, {
                        categorias: opcoesDeCategoria(categorias),
                        segmentos: segmentos ?? [],
                    })}
                    onFechar={() => setAlterandoPreco(false)}
                    onAlterado={(mensagem) => {
                        setAlterandoPreco(false);
                        Swal.fire(mensagem, "", "success");
                        setSelecao(vazia);
                        tabela.current?.update();
                    }}
                />
            )}

            <div className="produtos__lista">
                <Table
                    ref={tabela}
                    onData={aoCarregar}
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
                            placeholder: "Todos os grupos",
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
                            id: "selecao",
                            width: 44,
                            disableSortBy: true,
                            Header: function () {
                                const { selecao, pagina } = estado.current;
                                return (
                                    <input
                                        type="checkbox"
                                        className="produtos__check"
                                        aria-label="Selecionar os produtos desta página"
                                        checked={paginaInteira(selecao, pagina.ids)}
                                        onChange={() =>
                                            setSelecao((s) => alternarPagina(s, estado.current.pagina.ids))
                                        }
                                    />
                                );
                            },
                            Cell: function (cell: any) {
                                const produto = cell.row.original;
                                return (
                                    <input
                                        type="checkbox"
                                        className="produtos__check"
                                        aria-label={`Selecionar ${produto.title}`}
                                        checked={marcado(estado.current.selecao, produto.id)}
                                        onChange={() =>
                                            setSelecao((s) => alternar(s, produto.id, estado.current.pagina.ids))
                                        }
                                    />
                                );
                            },
                        },
                        {
                            Header: "Produto",
                            accessor: "title",
                            // Seleção 44 + 290 + 200 + 100 + Ações 240 + padding da linha cabem nos 900 px úteis em 1280 (#99).
                            width: 290,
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
                                                        ? "Inativo"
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
                            width: 200,
                            Cell: function (cell: any) {
                                const id = cell.row.original.categoria_id;
                                const todos = nos.current ?? [];
                                const no = todos.find((c) => c.id === id);
                                if (!no) return cell.value ?? "—";
                                // Caminho na árvore (Tipo › subtipo), como no módulo de Categorias.
                                return (
                                    <span className="produtos__caminho">
                                        {caminho(
                                            { ...no, parent_id: no.parent_id ?? null },
                                            todos.map((c) => ({ ...c, parent_id: c.parent_id ?? null }))
                                        ).map((n, i) => (
                                            <span
                                                key={n.id}
                                                className={i ? "produtos__caminho-filho" : "produtos__caminho-raiz"}
                                            >
                                                {n.title}
                                            </span>
                                        ))}
                                    </span>
                                );
                            },
                        },
                        {
                            Header: "Preço",
                            accessor: "quantidade.price",
                            width: 100,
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
