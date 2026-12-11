import { Card, Tag } from "@components";
import { rotuloDaVariante, VarianteCampo } from "./produtoVariantes";

type Props = {
    titulo: string;
    codigo: string;
    fotoUrl: string | null;
    ondeAparece: string | null;
    /** Já no formato digitado: "12,90". */
    preco: string;
    precoAntigo: string;
    embalagem: string | null;
    variantes: VarianteCampo[];
    grupos: string[];
    inativo: boolean;
};

/** Resumo de como o produto fica para o cliente, atualizado enquanto se digita. */
export const ProdutoPrevia = ({
    titulo,
    codigo,
    fotoUrl,
    ondeAparece,
    preco,
    precoAntigo,
    embalagem,
    variantes,
    grupos,
    inativo,
}: Props) => {
    const combinacoes = variantes.filter(rotuloDaVariante);

    return (
        <Card title="Como o cliente vê" className="produtos__previa">
            {fotoUrl ? (
                <img className="produtos__previa-foto" src={fotoUrl} alt="" />
            ) : (
                <div className="produtos__previa-foto produtos__previa-foto--vazia">
                    Sem foto ainda
                </div>
            )}
            <strong className="produtos__previa-titulo">
                {titulo || "Nome do produto"}
            </strong>
            <small className="produtos__dica">
                {[codigo && `Código ${codigo}`, ondeAparece]
                    .filter(Boolean)
                    .join(" · ") || "Sem código e sem categoria"}
            </small>
            <p className="produtos__previa-preco">
                {precoAntigo && <s>R$ {precoAntigo}</s>}{" "}
                {preco ? <strong>R$ {preco}</strong> : "Sem preço ainda"}
                {embalagem && <small> · {embalagem}</small>}
            </p>
            {combinacoes.length > 0 && (
                <ul className="produtos__previa-opcoes">
                    {combinacoes.map((linha, index) => (
                        <li key={index}>
                            {linha.cor.trim() && (
                                <span
                                    className="produtos__amostra"
                                    style={{ background: linha.hex || "none" }}
                                />
                            )}
                            {rotuloDaVariante(linha)}
                        </li>
                    ))}
                </ul>
            )}
            <div className="produtos__marcas">
                <Tag style={inativo ? "warning" : "success"}>
                    {inativo ? "Inativo · fora da loja" : "Ativo · na loja"}
                </Tag>
                <Tag style="info">
                    {grupos.length
                        ? `Só para: ${grupos.join(", ")}`
                        : "Todos os clientes veem"}
                </Tag>
            </div>
        </Card>
    );
};
