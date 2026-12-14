import api from "@cms/api";
import { Button, Select } from "@components";
import { useEffect, useRef, useState } from "react";
import Swal from "sweetalert2";
import {
    brl,
    confirmacaoDigitada,
    confirmacaoSimples,
    descreverOperacao,
    lerValor,
    Modo,
    MotivoFora,
    motivoFora,
    precisaDigitar,
    Previa,
    TODAS,
} from "./precoEmMassa";

type Props = {
    /** Corpo da seleção (#97): `ids[]` ou `todos` com os filtros. */
    selecao: Record<string, unknown>;
    todosDoFiltro: boolean;
    /** Filtros ativos em texto, para a confirmação digitada. */
    filtros: string[];
    onFechar: () => void;
    onAlterado: (mensagem: string) => void;
};

const MODOS: { id: Modo; rotulo: string; sufixo: string; ajuda?: string }[] = [
    { id: "definir", rotulo: "Definir preço", sufixo: "R$" },
    { id: "percentual", rotulo: "Aumentar/diminuir em %", sufixo: "%", ajuda: "Negativo diminui: -10 tira 10%." },
    { id: "valor", rotulo: "Aumentar/diminuir em R$", sufixo: "R$", ajuda: "Negativo diminui: -5 tira R$ 5,00." },
];

/** Modal "Alterar preço" da listagem de produtos (#166). A prévia vem do servidor, a cada mudança. */
export const AlterarPreco = ({ selecao, todosDoFiltro, filtros, onFechar, onAlterado }: Props) => {
    const [embalagem, setEmbalagem] = useState("");
    const [modo, setModo] = useState<Modo>("definir");
    const [texto, setTexto] = useState("");
    const [riscado, setRiscado] = useState(false);
    // `de`: os parâmetros com que a prévia foi calculada. O botão só libera se forem os do formulário agora.
    const [previa, setPrevia] = useState<(Previa & { de?: string }) | null>(null);
    const [aviso, setAviso] = useState("");
    const [versao, setVersao] = useState(0); // refaz a prévia (ex.: depois de um 409)
    const pedido = useRef(0);

    const valor = lerValor(texto);
    const valido = valor !== null && valor !== 0 && (modo !== "definir" || valor > 0) && embalagem !== "";
    const parametros = valido ? JSON.stringify({ embalagem, modo, valor, riscado }) : undefined;
    // "Todas as embalagens" só no ± %, que mantém a proporção entre elas.
    const embalagemDoModo = modo !== "percentual" && embalagem === TODAS ? previa?.grupos[0]?.chave ?? "" : embalagem;

    useEffect(() => {
        if (embalagemDoModo !== embalagem) setEmbalagem(embalagemDoModo);
    }, [embalagemDoModo, embalagem]);

    useEffect(() => {
        const atual = ++pedido.current;
        // Os grupos não dependem do valor: com o formulário incompleto, basta a 1ª prévia.
        if (!valido && previa) return;
        const corpo = valido ? { ...selecao, embalagem, modo, valor, riscado } : selecao;
        const t = setTimeout(async () => {
            try {
                const { data } = await api.post<Previa>("produtos/precos/previas", corpo);
                if (atual !== pedido.current) return; // chegou depois de uma mais nova
                setPrevia({ ...data, de: parametros });
                setEmbalagem((e) => e || data.grupos[0]?.chave || "");
            } catch {
                if (atual === pedido.current) setAviso("Não foi possível calcular a prévia. Confira os valores.");
            }
        }, valido ? 300 : 0);
        return () => clearTimeout(t);
    }, [embalagem, modo, texto, riscado, versao]); // eslint-disable-line react-hooks/exhaustive-deps

    // Mexeu no formulário: o aviso anterior (erro, 409) não vale mais.
    useEffect(() => setAviso(""), [embalagem, modo, texto, riscado]);

    useEffect(() => {
        const esc = (e: KeyboardEvent) => e.key === "Escape" && !Swal.isVisible() && onFechar();
        document.addEventListener("keydown", esc);
        return () => document.removeEventListener("keydown", esc);
    }, [onFechar]);

    const pronta = valido && previa?.de === parametros && previa?.alterar !== undefined;
    const calculando = valido && !pronta && !aviso;
    const n = pronta ? previa!.alterar! : 0;
    const fora = pronta ? Object.entries(previa!.fora!).filter(([, q]) => q > 0) : [];

    const alterar = () => {
        Swal.fire({
            ...(precisaDigitar(n, todosDoFiltro)
                ? confirmacaoDigitada(n, filtros, operacao)
                : confirmacaoSimples(n, operacao)),
            preConfirm: async () => {
                try {
                    const { data } = await api.post("produtos/precos/alteracoes", {
                        ...selecao, embalagem, modo, valor, riscado, esperado: n,
                    });
                    return data;
                } catch (error: any) {
                    if (error.response?.status === 409) return { conflito: true };
                    Swal.showValidationMessage(
                        `Não foi possível alterar: ${error.response?.data?.message ?? "tente de novo"}`
                    );
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then((r) => {
            if (!r.isConfirmed || !r.value) return;
            if (r.value.conflito) {
                setPrevia((p) => p && { ...p, de: undefined }); // a contagem velha não vale até a nova chegar
                setAviso("A seleção mudou desde a prévia. Confira a prévia nova antes de alterar.");
                setVersao((v) => v + 1);
                return;
            }
            onAlterado(r.value.message);
        });
    };

    const modoAtual = MODOS.find((m) => m.id === modo)!;
    const operacao = descreverOperacao(
        modo,
        valor ?? 0,
        embalagem === TODAS ? null : previa?.grupos.find((g) => g.chave === embalagem)?.label ?? "",
        riscado
    );

    return (
        <div className="modal modal--open preco-massa" role="dialog" aria-modal="true" aria-labelledby="preco-massa-titulo">
            <div className="modal__overlay" onClick={onFechar}></div>
            <div className="modal__wrap preco-massa__wrap">
                <h2 id="preco-massa-titulo" className="preco-massa__titulo">
                    Alterar preço
                    <small>{previa ? `${previa.selecionados === 1 ? "1 produto selecionado" : `${previa.selecionados} produtos selecionados`}` : ""}</small>
                </h2>

                <Select
                    name="preco-massa-embalagem"
                    label="Qual embalagem"
                    className="preco-massa__embalagem"
                    value={embalagem}
                    onChange={(e) => setEmbalagem(e.currentTarget.value)}
                >
                        {previa?.grupos.map((g) => (
                            <option key={g.chave} value={g.chave}>
                                {g.label} — {g.produtos}
                            </option>
                        ))}
                        {modo === "percentual" && (previa?.grupos.length ?? 0) > 1 && (
                            <option value={TODAS}>Todas as embalagens (mantém a proporção)</option>
                        )}
                </Select>

                <fieldset className="preco-massa__campo preco-massa__modos">
                    <legend>Como</legend>
                    {MODOS.map((m) => (
                        <label key={m.id} className="preco-massa__modo">
                            <input
                                type="radio"
                                name="modo"
                                value={m.id}
                                checked={modo === m.id}
                                // Com "Todas as embalagens", só o ± % (o único que mantém a proporção).
                                disabled={embalagem === TODAS && m.id !== "percentual"}
                                onChange={() => setModo(m.id)}
                            />
                            {m.rotulo}
                        </label>
                    ))}
                    <span className="preco-massa__valor">
                        {modoAtual.sufixo === "R$" && <span aria-hidden="true">R$</span>}
                        <input
                            type="text"
                            inputMode="decimal"
                            className="input__field"
                            aria-label={`${modoAtual.rotulo} (${modoAtual.sufixo})`}
                            value={texto}
                            onChange={(e) => setTexto(e.target.value)}
                            placeholder={modo === "definir" ? "0,00" : "0"}
                        />
                        {modoAtual.sufixo === "%" && <span aria-hidden="true">%</span>}
                    </span>
                    {modoAtual.ajuda && <small className="preco-massa__ajuda">{modoAtual.ajuda}</small>}
                </fieldset>

                <label className="preco-massa__riscado">
                    <input type="checkbox" checked={riscado} onChange={(e) => setRiscado(e.target.checked)} />
                    Mostrar o preço atual riscado
                    <small>Só onde o preço cai. Riscado menor ou igual ao preço novo é apagado.</small>
                </label>

                <section className="preco-massa__previa" aria-live="polite">
                    {aviso && <p className="preco-massa__aviso">{aviso}</p>}
                    {pronta ? (
                        <>
                            <p className="preco-massa__resumo">
                                <strong>Vai alterar {n}</strong>
                                {" · "}fora: {fora.reduce((s, [, q]) => s + q, 0)}
                            </p>
                            {fora.length > 0 && (
                                <ul className="preco-massa__fora">
                                    {fora.map(([motivo, q]) => (
                                        <li key={motivo}>
                                            {motivoFora(motivo as MotivoFora, q)}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {previa!.exemplos!.length > 0 && (
                                <table className="preco-massa__exemplos">
                                    <caption>Exemplos (maior variação primeiro)</caption>
                                    <tbody>
                                        {previa!.exemplos!.map((e) => (
                                            <tr key={`${e.produto_id}-${e.embalagem}`}>
                                                <td>
                                                    {e.title}
                                                    <small>{e.embalagem}</small>
                                                </td>
                                                <td className="preco-massa__antes">
                                                    {e.riscado_antes !== null && <s>{brl(e.riscado_antes)}</s>} {brl(e.antes)}
                                                </td>
                                                <td aria-hidden="true">→</td>
                                                <td className="preco-massa__depois">
                                                    {e.riscado_depois !== null && <s>{brl(e.riscado_depois)}</s>} <strong>{brl(e.depois)}</strong>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </>
                    ) : (
                        <p className="preco-massa__vazia">
                            {calculando ? "Calculando a prévia…" : valido ? "" : "Preencha o valor para ver a prévia."}
                        </p>
                    )}
                </section>

                <div className="preco-massa__acoes">
                    <Button type="button" style="default" onClick={onFechar}>
                        Cancelar
                    </Button>
                    <Button type="button" style="primary" disabled={!pronta || n === 0} onClick={alterar}>
                        {calculando
                            ? "Calculando…"
                            : pronta && n > 0
                              ? `Alterar ${n === 1 ? "1 produto" : `${n} produtos`}`
                              : "Alterar preço"}
                    </Button>
                </div>
            </div>
        </div>
    );
};
