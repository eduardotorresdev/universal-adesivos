import { Button, TextInput } from "@components";
import { Dispatch, SetStateAction, useState } from "react";
import Swal from "sweetalert2";
import {
    SUGESTOES_DE_NOME,
    totalDeCombinacoes,
    VariacaoCampo,
} from "./produtoVariacoes";
import {
    Cor,
    CORES_COMUNS,
    HEX_PADRAO,
    MAX_CORES,
    MAX_VARIANTES,
    montarCombinacoes,
    novaVariante,
    rotuloDaVariante,
    totalDeCores,
    trocarCor,
    VarianteCampo,
} from "./produtoVariantes";

type Props = {
    variantes: VarianteCampo[];
    setVariantes: Dispatch<SetStateAction<VarianteCampo[]>>;
    variacoes: VariacaoCampo[];
    setVariacoes: Dispatch<SetStateAction<VariacaoCampo[]>>;
    /** Erro a mostrar junto da seção (só depois de tentar salvar). */
    erro: string | null;
};

/**
 * Seção "Cores e versões" do cadastro: monta as combinações (versão × cor) de uma vez
 * e deixa ajustar cada linha. A grade antiga (ADR 0019) só aparece sem variantes.
 */
export const CoresEVersoes = ({
    variantes,
    setVariantes,
    variacoes,
    setVariacoes,
    erro,
}: Props) => {
    const [versoes, setVersoes] = useState("");
    const [cores, setCores] = useState<Cor[]>([]);

    const depois = montarCombinacoes(versoes, cores, variantes);
    const novas = depois.length - variantes.filter(rotuloDaVariante).length;
    const coresDemais = totalDeCores(depois) > MAX_CORES;
    const linhasDemais = depois.length > MAX_VARIANTES;

    const editar = (index: number, nova: VarianteCampo) =>
        setVariantes((atuais) =>
            atuais.map((linha, i) => (i === index ? nova : linha))
        );
    const editarVariacao = (
        index: number,
        campo: keyof VariacaoCampo,
        valor: string
    ) =>
        setVariacoes((atuais) =>
            atuais.map((linha, i) =>
                i === index ? { ...linha, [campo]: valor } : linha
            )
        );
    const combinacoesAntigas = totalDeCombinacoes(variacoes);
    const temGradeAntiga = variacoes.some((v) => v.nome || v.valores);

    return (
        <>
            <p className="produtos__dica">
                Use quando o mesmo produto existe em mais de uma cor ou versão
                (ex.: vermelha KS, preta ES). O cliente diz quantas quer de
                cada uma. O preço é o mesmo para todas. Se o produto é um só,
                pule esta parte.
            </p>

            <fieldset className="produtos__montador">
                <legend>Montar as combinações</legend>
                <TextInput
                    name="montador_versoes"
                    label="Versões, separadas por vírgula"
                    placeholder="ex.: KS, ES, KSR"
                    helperText="Deixe vazio se só muda a cor."
                    value={versoes}
                    onChange={(e) => setVersoes(e.currentTarget.value)}
                />
                <span className="input__label" id="montador_cores">
                    Cores (toque para marcar, até {MAX_CORES})
                </span>
                <div
                    className="produtos__cores"
                    role="group"
                    aria-labelledby="montador_cores"
                >
                    {CORES_COMUNS.map((cor) => {
                        const marcada = cores.some((c) => c.nome === cor.nome);
                        return (
                            <button
                                type="button"
                                key={cor.nome}
                                className={`produtos__chip ${
                                    marcada ? "produtos__chip--marcado" : ""
                                }`}
                                aria-pressed={marcada}
                                onClick={() =>
                                    setCores((atuais) =>
                                        marcada
                                            ? atuais.filter(
                                                  (c) => c.nome !== cor.nome
                                              )
                                            : [...atuais, cor]
                                    )
                                }
                            >
                                <span
                                    className="produtos__amostra"
                                    style={{ background: cor.hex }}
                                />
                                {cor.nome}
                            </button>
                        );
                    })}
                </div>
                <p className="produtos__dica">
                    Não achou a cor? Monte com as que tem e use "Adicionar uma
                    linha" para escrever o nome e escolher o tom.
                </p>
                {(coresDemais || linhasDemais) && (
                    <p className="produtos__erro" role="alert">
                        {coresDemais
                            ? `Um produto pode ter no máximo ${MAX_CORES} cores. Desmarque alguma.`
                            : `Um produto pode ter no máximo ${MAX_VARIANTES} combinações.`}
                    </p>
                )}
                <Button
                    type="button"
                    style="secondary"
                    disabled={novas <= 0 || coresDemais || linhasDemais}
                    onClick={() => {
                        setVariantes(depois);
                        setVersoes("");
                        setCores([]);
                    }}
                >
                    {novas > 1
                        ? `Montar ${novas} combinações`
                        : novas === 1
                        ? "Montar 1 combinação"
                        : "Montar combinações"}
                </Button>
            </fieldset>

            {variantes.length > 0 && (
                <>
                    <h4 className="produtos__subtitulo">
                        Combinações deste produto
                    </h4>
                    <div className="produtos__variantes">
                        {variantes.map((linha, index) => {
                            const nome =
                                rotuloDaVariante(linha) || `linha ${index + 1}`;
                            const outras = variantes.filter(
                                (_, i) => i !== index
                            );
                            return (
                                <div className="produtos__variante" key={index}>
                                    <TextInput
                                        name={`variante_versao_${index}`}
                                        label="Versão"
                                        maxLength={30}
                                        placeholder="ex.: KS"
                                        value={linha.versao}
                                        onChange={(e) =>
                                            editar(index, {
                                                ...linha,
                                                versao: e.currentTarget.value,
                                            })
                                        }
                                    />
                                    <TextInput
                                        name={`variante_cor_${index}`}
                                        label="Cor"
                                        maxLength={20}
                                        placeholder="ex.: Vermelha"
                                        value={linha.cor}
                                        errorMessage={
                                            linha.cor.trim() && !linha.hex
                                                ? "Escolha o tom ao lado."
                                                : undefined
                                        }
                                        onChange={(e) =>
                                            editar(
                                                index,
                                                trocarCor(
                                                    linha,
                                                    e.currentTarget.value,
                                                    outras
                                                )
                                            )
                                        }
                                    />
                                    <label
                                        className={`produtos__variante-hex ${
                                            linha.hex
                                                ? ""
                                                : "produtos__variante-hex--vazio"
                                        }`}
                                    >
                                        <span>Tom</span>
                                        <input
                                            type="color"
                                            aria-label={`Tom da cor de ${nome}`}
                                            value={linha.hex || HEX_PADRAO}
                                            onChange={(e) =>
                                                editar(index, {
                                                    ...linha,
                                                    hex: e.currentTarget.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        className="produtos__link produtos__link--perigo"
                                        aria-label={`Remover ${nome}`}
                                        onClick={() =>
                                            setVariantes((atuais) =>
                                                atuais.filter(
                                                    (_, i) => i !== index
                                                )
                                            )
                                        }
                                    >
                                        Remover
                                    </button>
                                </div>
                            );
                        })}
                    </div>
                </>
            )}

            {erro && (
                <p className="produtos__erro" role="alert" data-erro>
                    {erro}
                </p>
            )}

            <div className="produtos__variantes-acoes">
                <button
                    type="button"
                    className="produtos__link"
                    disabled={variantes.length >= MAX_VARIANTES}
                    onClick={() =>
                        setVariantes((atuais) => [...atuais, novaVariante()])
                    }
                >
                    + Adicionar uma linha
                </button>
                {variantes.length > 0 && (
                    <>
                        <span className="produtos__dica">
                            {totalDeCores(variantes)} de {MAX_CORES} cores
                        </span>
                        <button
                            type="button"
                            className="produtos__link produtos__link--perigo"
                            onClick={async () => {
                                const resposta = await Swal.fire({
                                    title: "Remover todas as combinações?",
                                    text: "O produto volta a ser vendido sem escolha de cor ou versão. Só vale depois de salvar.",
                                    icon: "warning",
                                    showCancelButton: true,
                                    confirmButtonText: "Sim, remover todas",
                                    confirmButtonColor: "#e55353",
                                    cancelButtonText: "Não",
                                });
                                if (resposta.isConfirmed) setVariantes([]);
                            }}
                        >
                            Remover todas
                        </button>
                    </>
                )}
            </div>

            {/* Grade antiga (ADR 0019): só sem variantes; com elas não é validada nem enviada. */}
            {variantes.length === 0 && (
                <details className="produtos__avancado" open={temGradeAntiga}>
                    <summary>
                        Outro tipo de opção (ex.: ano ou tamanho)
                    </summary>
                    <p className="produtos__dica">
                        Para opções que não são cor nem versão. Dê um nome
                        (ex.: Ano) e escreva as opções separadas por vírgula. O
                        cliente vê uma grade e informa a quantidade de cada
                        combinação.
                    </p>
                    <div className="produtos__variacoes">
                        {variacoes.map((linha, index) => (
                            <div className="produtos__variacao" key={index}>
                                <TextInput
                                    name={`variacao_nome_${index}`}
                                    label={`Nome da opção ${index + 1}`}
                                    placeholder={`ex.: ${SUGESTOES_DE_NOME[index]}`}
                                    value={linha.nome}
                                    onChange={(e) =>
                                        editarVariacao(
                                            index,
                                            "nome",
                                            e.currentTarget.value
                                        )
                                    }
                                />
                                <TextInput
                                    name={`variacao_valores_${index}`}
                                    label="Opções, separadas por vírgula"
                                    placeholder="ex.: KS, ES, KSR"
                                    value={linha.valores}
                                    onChange={(e) =>
                                        editarVariacao(
                                            index,
                                            "valores",
                                            e.currentTarget.value
                                        )
                                    }
                                />
                            </div>
                        ))}
                    </div>
                    {combinacoesAntigas > 0 && (
                        <p className="produtos__dica">
                            {combinacoesAntigas === 1
                                ? "O cliente vai ver 1 combinação."
                                : `O cliente vai ver ${combinacoesAntigas} combinações.`}
                            {combinacoesAntigas > 40 &&
                                " É uma grade longa: confira se todas as opções são mesmo necessárias."}
                        </p>
                    )}
                </details>
            )}
        </>
    );
};
