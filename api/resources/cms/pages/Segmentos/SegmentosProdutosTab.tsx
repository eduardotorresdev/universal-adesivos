import { useRef, useState } from "react";
import { toast } from "react-toastify";
import { Button, Card, Select } from "@components";
import { useHttp } from "@cms/hooks";
import Table from "@cms/components/Table/Table";
import api from "@cms/api";
import { ProdutoAutocomplete } from "@cms/components/ProdutoPicker/ProdutoAutocomplete";
import { ProdutoOpcao } from "@cms/components/ProdutoPicker/produtoPicker";

interface CategoriaOpcao {
    id: number;
    title: string;
}

interface CategoriaVinculada extends CategoriaOpcao {
    produtos_count: number;
}

interface SegmentosProdutosTabProps {
    segmentoId: string;
}

// Vínculo de Produtos do lado do Segmento (ADR 0015 — a outra ponta do mesmo
// pivot `produto_segmento` é o multi-select no form de Produto, #122). Ligar
// um produto aqui é o que o torna exclusivo aos clientes deste segmento.
export const SegmentosProdutosTab = ({
    segmentoId,
}: SegmentosProdutosTabProps) => {
    const tableRef = useRef<{ update: () => void }>(null);
    const [produtoSelecionado, setProdutoSelecionado] =
        useState<ProdutoOpcao | null>(null);
    const [adicionando, setAdicionando] = useState(false);
    // #181: categoria inteira exclusiva do segmento (ex.: "Adesivos de moto").
    // O vínculo fica guardado: produto cadastrado nela depois já nasce exclusivo.
    const {
        data: categorias,
        loading: loadingCategorias,
        error: erroCategorias,
    } = useHttp<CategoriaOpcao>({ url: "categorias/nos?grupo=tipo", method: "get" });
    const { data: vinculadas, fetchData: recarregarVinculadas } =
        useHttp<CategoriaVinculada>({
            url: `segmentos/${segmentoId}/categorias`,
            method: "get",
        });
    const [categoriaId, setCategoriaId] = useState("");
    const [vinculandoCategoria, setVinculandoCategoria] = useState(false);
    const [desvinculandoId, setDesvinculandoId] = useState<number | null>(null);

    const vinculadasIds = new Set(vinculadas.map((c) => c.id));
    const disponiveis = categorias.filter((c) => !vinculadasIds.has(c.id));

    const vincularCategoria = async () => {
        const categoria = categorias.find((c) => String(c.id) === categoriaId);
        if (!categoria) return;

        if (
            !window.confirm(
                `Tornar "${categoria.title}" exclusiva deste segmento?\n\n` +
                    "Todos os produtos dela passam a aparecer só para os clientes deste segmento. " +
                    "Os demais clientes e os visitantes deixam de ver esses produtos e a categoria no site e no app."
            )
        )
            return;

        setVinculandoCategoria(true);
        try {
            const response = await api.post(
                `segmentos/${segmentoId}/categorias`,
                { categoria_id: categoria.id }
            );
            toast.success(response.data.message);
            setCategoriaId("");
            recarregarVinculadas();
            tableRef.current?.update();
        } catch (e: any) {
            toast.error(
                e.response?.data?.message ||
                    "Ocorreu um erro ao vincular a categoria ao segmento"
            );
        } finally {
            setVinculandoCategoria(false);
        }
    };

    const desvincularCategoria = async (categoria: CategoriaVinculada) => {
        if (
            !window.confirm(
                `Liberar "${categoria.title}" para todos?\n\n` +
                    "Os produtos dela saem deste segmento e voltam a aparecer para todos os clientes."
            )
        )
            return;

        setDesvinculandoId(categoria.id);
        try {
            const response = await api.delete(
                `segmentos/${segmentoId}/categorias/${categoria.id}`
            );
            toast.success(response.data.message);
            recarregarVinculadas();
            tableRef.current?.update();
        } catch (e: any) {
            toast.error(
                e.response?.data?.message ||
                    "Ocorreu um erro ao desvincular a categoria"
            );
        } finally {
            setDesvinculandoId(null);
        }
    };

    const adicionarProduto = async () => {
        if (!produtoSelecionado) return;

        setAdicionando(true);
        try {
            const response = await api.post(
                `segmentos/${segmentoId}/produtos`,
                { produto_id: produtoSelecionado.id }
            );
            toast.success(response.data.message);
            setProdutoSelecionado(null);
            tableRef.current?.update();
        } catch (e: any) {
            toast.error(
                e.response?.data?.message ||
                    "Ocorreu um erro ao vincular o produto ao segmento"
            );
        } finally {
            setAdicionando(false);
        }
    };

    return (
        <Card
            span="full"
            title="Produtos exclusivos deste segmento"
            subtitle="Os produtos desta lista só aparecem para os clientes deste segmento."
        >
            <div className="segmentos__roster-busca">
                <ProdutoAutocomplete
                    label="Vincular produto"
                    value={produtoSelecionado}
                    onSelect={setProdutoSelecionado}
                    onClear={() => setProdutoSelecionado(null)}
                />
                <Button
                    type="button"
                    style="primary"
                    disabled={!produtoSelecionado}
                    loading={adicionando}
                    onClick={adicionarProduto}
                >
                    Vincular ao segmento
                </Button>
            </div>

            <div className="segmentos__roster-busca segmentos__roster-busca--com-dica">
                <Select
                    name="segmento_categoria_id"
                    label="Tornar uma categoria inteira exclusiva"
                    value={categoriaId}
                    onChange={(e) => setCategoriaId(e.currentTarget.value)}
                >
                    <option value="">
                        {loadingCategorias ? "Carregando..." : "Selecionar"}
                    </option>
                    {disponiveis.map((categoria) => (
                        <option key={categoria.id} value={categoria.id}>
                            {categoria.title}
                        </option>
                    ))}
                </Select>
                <Button
                    type="button"
                    style="secondary"
                    disabled={!categoriaId}
                    loading={vinculandoCategoria}
                    onClick={vincularCategoria}
                >
                    Tornar exclusiva
                </Button>
            </div>
            <p className="segmentos__form-hint-inline segmentos__roster-dica">
                {erroCategorias
                    ? "Não foi possível carregar as categorias. Recarregue a página."
                    : "Todos os produtos da categoria passam a aparecer só para os clientes deste segmento, inclusive os que você cadastrar nela depois."}
            </p>

            {vinculadas.length > 0 && (
                <ul className="segmentos__categorias">
                    {vinculadas.map((categoria) => (
                        <li key={categoria.id}>
                            <span>
                                <strong>{categoria.title}</strong>
                                {" · "}
                                {categoria.produtos_count === 1
                                    ? "1 produto"
                                    : `${categoria.produtos_count} produtos`}
                            </span>
                            <Button
                                type="button"
                                style="secondary"
                                loading={desvinculandoId === categoria.id}
                                onClick={() => desvincularCategoria(categoria)}
                            >
                                Liberar para todos
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <Table
                ref={tableRef}
                url={`segmentos/${segmentoId}/produtos`}
                id={false}
                deleteUrl={(produtoId: number) =>
                    `segmentos/${segmentoId}/produtos/${produtoId}`
                }
                onRemove={() =>
                    toast.success("Produto desvinculado do segmento")
                }
                // Herdado da categoria exclusiva só sai pela categoria (#115).
                canDelete={(row: { origem?: string }) => row.origem !== "categoria"}
                columns={[
                    { Header: "Título", accessor: "title" },
                    {
                        Header: "Vínculo",
                        accessor: "via_categoria",
                        Cell: ({ row }: any) =>
                            row.original.origem === "categoria"
                                ? `via categoria ${row.original.via_categoria}`
                                : "manual",
                    },
                ]}
                emptyState="Nenhum produto vinculado a este segmento ainda."
            />
        </Card>
    );
};
