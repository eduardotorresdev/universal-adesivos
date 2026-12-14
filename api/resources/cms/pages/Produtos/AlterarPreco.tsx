import api from "@cms/api";
import { Button, Select } from "@components";
import { useEffect, useRef, useState } from "react";
import Swal from "sweetalert2";
import {
    brl,
    confirmacaoDigitada,
    confirmacaoSimples,
    contagem,
    erroDoPreco,
    foraDaAlteracao,
    ItemPrevia,
    lerValor,
    perdemRiscado,
    precisaDigitar,
    textoDaConfirmacao,
    Previa,
    tituloDaConfirmacao,
} from "./precoEmMassa";

type Props = {
    /** Corpo da seleção (#97): `ids[]` ou `todos` com os filtros. */
    selecao: Record<string, unknown>;
    todosDoFiltro: boolean;
    /** Filtros ativos em texto, para a confirmação de "todos do filtro" ([] = sem filtro). */
    filtros: string[];
    onFechar: () => void;
    onAlterado: (mensagem: string) => void;
};

/** "~~R$ 29,90~~ R$ 15,90" (com riscado) ou só o preço. */
const DePara = ({ riscado, preco, forte }: { riscado: number | null; preco: number; forte?: boolean }) => (
    <>
        {riscado !== null && <s>{brl(riscado)}</s>} {forte ? <strong>{brl(preco)}</strong> : brl(preco)}
    </>
);

const Linha = ({ item }: { item: ItemPrevia }) => (
    <tr>
        <td>
            {item.title}
            <small>{item.embalagem}</small>
        </td>
        <td className="preco-massa__antes">
            <DePara riscado={item.riscado_antes} preco={item.antes} />
        </td>
        <td aria-hidden="true">→</td>
        <td className="preco-massa__depois">
            <DePara riscado={item.riscado_depois} preco={item.depois} forte />
            {item.riscado_antes !== null && item.riscado_depois === null && <small>sem o riscado</small>}
        </td>
    </tr>
);

/**
 * Modal "Alterar preço" da listagem de produtos (#166): preço novo (absoluto) numa embalagem e, se
 * promocional, o preço antigo riscado. A prévia, com a lista paginada do que muda, vem do servidor.
 */
export const AlterarPreco = ({ selecao, todosDoFiltro, filtros, onFechar, onAlterado }: Props) => {
    const [embalagem, setEmbalagem] = useState("");
    const [textoPreco, setTextoPreco] = useState("");
    const [promocional, setPromocional] = useState(false);
    const [textoAntigo, setTextoAntigo] = useState("");
    const [pagina, setPagina] = useState(1);
    // `de`: os parâmetros com que a prévia foi calculada. O botão só libera se forem os do formulário agora.
    const [previa, setPrevia] = useState<(Previa & { de?: string }) | null>(null);
    const [aviso, setAviso] = useState("");
    const [versao, setVersao] = useState(0); // refaz a prévia (ex.: depois de um 409)
    const pedido = useRef(0);
    const parametrosPedidos = useRef<string>();

    const preco = lerValor(textoPreco);
    const antigo = promocional ? lerValor(textoAntigo) : null;
    const erro = erroDoPreco(preco, antigo, promocional);
    const valido = !erro && embalagem !== "";
    const parametros = valido ? JSON.stringify({ embalagem, preco, antigo }) : undefined;
    const grupo = previa?.grupos.find((g) => g.chave === embalagem);

    // Mudou o formulário: volta para a 1ª página da lista.
    useEffect(() => setPagina(1), [parametros]);

    useEffect(() => {
        const atual = ++pedido.current;
        // Os grupos não dependem do preço: com o formulário incompleto, basta a 1ª prévia.
        if (!valido && previa) return;
        const corpo = valido ? { ...selecao, embalagem, preco, prev_price: antigo, pagina } : selecao;
        // Só a mudança de parâmetro espera a digitação; trocar de página (ou refazer) é imediato.
        const espera = valido && parametros !== parametrosPedidos.current ? 300 : 0;
        parametrosPedidos.current = parametros;
        const t = setTimeout(async () => {
            try {
                const { data } = await api.post<Previa>("produtos/precos/previas", corpo);
                if (atual !== pedido.current) return; // chegou depois de uma mais nova
                setPrevia({ ...data, de: parametros });
                setEmbalagem((e) => e || data.grupos[0]?.chave || "");
            } catch {
                if (atual === pedido.current) setAviso("Não foi possível calcular a prévia. Confira os valores.");
            }
        }, espera);
        return () => clearTimeout(t);
    }, [parametros, pagina, versao]); // eslint-disable-line react-hooks/exhaustive-deps

    // Mexeu no formulário: o aviso anterior (erro, 409) não vale mais.
    useEffect(() => setAviso(""), [embalagem, textoPreco, promocional, textoAntigo]);

    useEffect(() => {
        const esc = (e: KeyboardEvent) => e.key === "Escape" && !Swal.isVisible() && onFechar();
        document.addEventListener("keydown", esc);
        return () => document.removeEventListener("keydown", esc);
    }, [onFechar]);

    const pronta = valido && previa?.de === parametros && previa?.alterar !== undefined;
    const calculando = valido && !pronta && !aviso;
    const n = pronta ? previa!.alterar! : 0;
    // Erro só depois de digitar algo: o campo vazio não precisa de bronca.
    const mostrarErro = erro && (textoPreco.trim() !== "" || (promocional && textoAntigo.trim() !== ""));
    const fora = pronta ? foraDaAlteracao(previa!.fora!, grupo?.label ?? "") : "";

    const alterar = () => {
        const titulo = tituloDaConfirmacao(preco!, antigo);
        const lojaInteira = todosDoFiltro && filtros.length === 0 && n === previa!.selecionados;
        const texto = textoDaConfirmacao(n, grupo?.label ?? "", lojaInteira);
        Swal.fire({
            ...(precisaDigitar(n, todosDoFiltro)
                ? confirmacaoDigitada(n, titulo, texto, todosDoFiltro ? filtros : [])
                : confirmacaoSimples(titulo, texto)),
            preConfirm: async () => {
                try {
                    const { data } = await api.post("produtos/precos/alteracoes", {
                        ...selecao, embalagem, preco, prev_price: antigo, esperado: n,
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

    const campoPreco = (
        <input
            type="text"
            inputMode="decimal"
            className="input__field"
            aria-label="Novo preço (R$)"
            value={textoPreco}
            onChange={(e) => setTextoPreco(e.target.value)}
            placeholder="0,00"
        />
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
                </Select>

                <label className="preco-massa__promocional">
                    <input type="checkbox" checked={promocional} onChange={(e) => setPromocional(e.target.checked)} />
                    Preço promocional
                    {!promocional && (grupo?.com_riscado ?? 0) > 0 && <small>{perdemRiscado(grupo!.com_riscado)}</small>}
                </label>

                <div className="preco-massa__campo">
                    <span className="preco-massa__precos">
                        {promocional ? (
                            <>
                                De R$
                                <input
                                    type="text"
                                    inputMode="decimal"
                                    className="input__field"
                                    aria-label="Preço antigo (R$)"
                                    value={textoAntigo}
                                    onChange={(e) => setTextoAntigo(e.target.value)}
                                    placeholder="0,00"
                                />
                                por R$
                            </>
                        ) : (
                            <>
                                <span className="preco-massa__rotulo">Novo preço</span>
                                R$
                            </>
                        )}
                        {campoPreco}
                    </span>
                    {mostrarErro && <small className="preco-massa__erro">{erro}</small>}
                </div>


                {aviso && <p className="preco-massa__aviso">{aviso}</p>}

                {valido && (
                    <section className="preco-massa__previa" aria-live="polite">
                        {pronta ? (
                            <>
                                <p className="preco-massa__contagem">{contagem(n)}</p>
                                {fora && <p className="preco-massa__fora">{fora}</p>}
                                {previa!.itens!.length > 0 && (
                                    <div className="preco-massa__lista">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Produto</th>
                                                    <th className="preco-massa__antes">Antes</th>
                                                    <th aria-hidden="true"></th>
                                                    <th className="preco-massa__depois">Depois</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {previa!.itens!.map((item) => (
                                                    <Linha key={`${item.produto_id}-${item.embalagem}`} item={item} />
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                {previa!.paginacao!.ultima_pagina > 1 && (
                                    <nav className="preco-massa__paginacao" aria-label="Páginas da prévia">
                                        <button type="button" disabled={pagina <= 1} onClick={() => setPagina((p) => p - 1)}>
                                            ‹ Anterior
                                        </button>
                                        <span>
                                            Página {previa!.paginacao!.pagina} de {previa!.paginacao!.ultima_pagina}
                                        </span>
                                        <button
                                            type="button"
                                            disabled={pagina >= previa!.paginacao!.ultima_pagina}
                                            onClick={() => setPagina((p) => p + 1)}
                                        >
                                            Próxima ›
                                        </button>
                                    </nav>
                                )}
                            </>
                        ) : (
                            calculando && <p className="preco-massa__calculando">Calculando a prévia…</p>
                        )}
                    </section>
                )}

                <div className="preco-massa__acoes">
                    <Button type="button" style="secondary" onClick={onFechar}>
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
