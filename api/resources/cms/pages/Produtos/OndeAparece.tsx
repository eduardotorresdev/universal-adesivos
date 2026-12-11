import { Select } from "@components";
import { UseFormRegister } from "react-hook-form";
import {
    alternarNo,
    CategoriaOpcao,
    montarEscolhas,
    No,
} from "./produtoCategorias";

type Props = {
    register: UseFormRegister<any>;
    erro?: string;
    carregando: boolean;
    opcoes: CategoriaOpcao[];
    /** Tipo principal escolhido (`categoria_id`). */
    principalId: number;
    /** Nós da árvore, ou null enquanto a API não tem a árvore (fica só a categoria). */
    nos: No[] | null;
    /** Nós extras do produto: outros tipos, marcas, modelos e detalhes. */
    extras: number[];
    setExtras: (extras: number[]) => void;
};

/**
 * Seção "Onde aparece": o tipo principal (`categoria_id`) e, quando a API tem a árvore da
 * ADR 0022, marca › modelo, detalhes e tipos adicionais (ver docs/arvore-api-contrato.md).
 */
export const OndeAparece = ({
    register,
    erro,
    carregando,
    opcoes,
    principalId,
    nos,
    extras,
    setExtras,
}: Props) => {
    const escolhas = nos ? montarEscolhas(nos) : null;
    const motivo = nos?.find((no) => no.id === principalId)?.visibilidade
        ?.motivo;
    const temModelo = !!nos?.some(
        (no) =>
            no.grupo === "moto" && no.parent_id !== null && extras.includes(no.id)
    );

    const chip = (no: No) => {
        const marcado = extras.includes(no.id);
        return (
            <button
                type="button"
                key={no.id}
                className={`produtos__chip ${
                    marcado ? "produtos__chip--marcado" : ""
                }`}
                aria-pressed={marcado}
                onClick={() => setExtras(alternarNo(extras, no, nos ?? []))}
            >
                {no.title}
            </button>
        );
    };

    return (
        <>
            <Select
                name="categoria_id"
                register={register}
                label={nos ? "Tipo de produto" : "Categoria"}
                helperText={
                    nos
                        ? "O que o produto é: protetor, faixa, cartela..."
                        : "Não achou? Crie a categoria em Categorias e volte aqui."
                }
                errorMessage={erro}
            >
                <option value={0}>
                    {carregando ? "Carregando..." : "Escolha"}
                </option>
                {opcoes.map((categoria) => (
                    <option key={categoria.id} value={categoria.id}>
                        {categoria.rotulo}
                    </option>
                ))}
            </Select>
            {motivo && (
                <p className="produtos__dica produtos__dica--aviso" role="status">
                    Este tipo só aparece para clientes exclusivos ({motivo}).
                    O produto também vai ficar exclusivo.
                </p>
            )}

            {escolhas && (
                <>
                    <fieldset className="produtos__grupo">
                        <legend>Marca e modelo da moto</legend>
                        <p className="produtos__dica">
                            Toque na marca e depois nos modelos em que o
                            produto serve. Pode marcar mais de um. Se serve em
                            qualquer moto da marca, marque só a marca.
                        </p>
                        <div className="produtos__cores">
                            {escolhas.marcas.map(({ marca }) => chip(marca))}
                        </div>
                        {escolhas.marcas
                            .filter(
                                ({ marca, modelos }) =>
                                    extras.includes(marca.id) &&
                                    modelos.length > 0
                            )
                            .map(({ marca, modelos }) => (
                                <div key={marca.id}>
                                    <span className="input__label">
                                        Modelos {marca.title}
                                    </span>
                                    <div className="produtos__cores">
                                        {modelos.map(chip)}
                                    </div>
                                </div>
                            ))}
                        {temModelo && (
                            <p className="produtos__dica">
                                Com modelo marcado, o produto aparece só nesses
                                modelos.
                            </p>
                        )}
                    </fieldset>

                    {escolhas.detalhes.length > 0 && (
                        <fieldset className="produtos__grupo">
                            <legend>Detalhes (opcional)</legend>
                            <p className="produtos__dica">
                                Ajudam o cliente a filtrar. Marque só o que
                                vale para este produto.
                            </p>
                            {escolhas.detalhes.map((detalhe) => (
                                <div key={detalhe.grupo}>
                                    <span className="input__label">
                                        {detalhe.titulo}
                                    </span>
                                    <div className="produtos__cores">
                                        {detalhe.nos.map(chip)}
                                    </div>
                                </div>
                            ))}
                        </fieldset>
                    )}

                    <details
                        className="produtos__avancado"
                        open={escolhas.tipos.some(
                            (tipo) =>
                                tipo.id !== principalId &&
                                extras.includes(tipo.id)
                        )}
                    >
                        <summary>Aparece também em outro tipo</summary>
                        <p className="produtos__dica">
                            Para o cliente achar o mesmo produto em mais de um
                            lugar da loja.
                        </p>
                        <div className="produtos__cores">
                            {escolhas.tipos
                                .filter((tipo) => tipo.id !== principalId)
                                .map(chip)}
                        </div>
                    </details>
                </>
            )}
        </>
    );
};
