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
                O cliente escolhe uma destas na página do produto, pelo mesmo preço. Produto único? Pule esta parte.
            </p>

            <div className="cv__montador">
                <div className="onde__linha" role="group" aria-labelledby="montador_cores">
                    <div className="onde__lado" id="montador_cores">
                        Cores
                        <small>até {MAX_CORES}</small>
                        {cores.length > 0 && <span className="onde__contagem">{cores.length}</span>}
                    </div>
                    <div className="onde__opcoes">
                        {CORES_COMUNS.map((cor) => {
                            const marcada = cores.some((c) => c.nome === cor.nome);
                            return (
                                <button
                                    type="button"
                                    key={cor.nome}
                                    className={`onde__chip cv__cor ${marcada ? "onde__chip--marcado" : ""}`}
                                    aria-pressed={marcada}
                                    onClick={() =>
                                        setCores((atuais) =>
                                            marcada ? atuais.filter((c) => c.nome !== cor.nome) : [...atuais, cor]
                                        )
                                    }
                                >
                                    <span className="produtos__amostra" style={{ background: cor.hex }} />
                                    {cor.nome}
                                </button>
                            );
                        })}
                    </div>
                </div>
                <div className="onde__linha">
                    <label className="onde__lado" htmlFor="montador_versoes">
                        Versões
                        <small>opcional</small>
                    </label>
                    <div>
                        <TextInput
                            name="montador_versoes"
                            placeholder="Separadas por vírgula, ex.: KS, ES, KSR"
                            value={versoes}
                            onChange={(e) => setVersoes(e.currentTarget.value)}
                        />
                    </div>
                </div>
                <div className="cv__montar">
                    {(coresDemais || linhasDemais) && (
                        <p className="produtos__erro" role="alert">
                            {coresDemais
                                ? `No máximo ${MAX_CORES} cores por produto. Desmarque alguma.`
                                : `No máximo ${MAX_VARIANTES} combinações por produto.`}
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
                        {novas > 1 ? `Montar ${novas} combinações` : novas === 1 ? "Montar 1 combinação" : "Montar combinações"}
                    </Button>
                </div>
            </div>

            {variantes.length > 0 && (
                <div className="cv__lista" role="table" aria-label="Combinações deste produto">
                    <div className="cv__linha cv__linha--cabeca" role="row">
                        <span role="columnheader">Tom</span>
                        <span role="columnheader">Cor</span>
                        <span role="columnheader">Versão</span>
                        <span role="columnheader" className="cv__oculto">Remover</span>
                    </div>
                    {variantes.map((linha, index) => {
                        const nome = rotuloDaVariante(linha) || `linha ${index + 1}`;
                        const outras = variantes.filter((_, i) => i !== index);
                        const semTom = !!linha.cor.trim() && !linha.hex;
                        return (
                            <div className="cv__linha" role="row" key={index}>
                                <label className={`cv__tom ${semTom ? "cv__tom--vazio" : ""}`} role="cell" title={semTom ? "Escolha o tom" : "Mudar o tom"}>
                                    <input
                                        type="color"
                                        aria-label={`Tom da cor de ${nome}`}
                                        value={linha.hex || HEX_PADRAO}
                                        onChange={(e) => editar(index, { ...linha, hex: e.currentTarget.value })}
                                    />
                                </label>
                                <input
                                    role="cell"
                                    className="cv__campo"
                                    aria-label={`Cor de ${nome}`}
                                    maxLength={20}
                                    placeholder="ex.: Vermelha"
                                    value={linha.cor}
                                    onChange={(e) => editar(index, trocarCor(linha, e.currentTarget.value, outras))}
                                />
                                <input
                                    role="cell"
                                    className="cv__campo"
                                    aria-label={`Versão de ${nome}`}
                                    maxLength={30}
                                    placeholder="—"
                                    value={linha.versao}
                                    onChange={(e) => editar(index, { ...linha, versao: e.currentTarget.value })}
                                />
                                <button
                                    type="button"
                                    role="cell"
                                    className="cv__tirar"
                                    aria-label={`Remover ${nome}`}
                                    title={`Remover ${nome}`}
                                    onClick={() => setVariantes((atuais) => atuais.filter((_, i) => i !== index))}
                                >
                                    ×
                                </button>
                                {semTom && <span className="cv__aviso">Escolha o tom da cor ao lado.</span>}
                            </div>
                        );
                    })}
                </div>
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
                    + Adicionar linha (outra cor)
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
                        Dê um nome (ex.: Ano) e as opções separadas por vírgula.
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
