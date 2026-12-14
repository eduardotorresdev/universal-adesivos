import { KeyboardEvent, ReactNode, useState } from "react";
import { toast } from "react-toastify";
import { anoDoTexto, caminho, corpoDoPost, criarNo, filhosDe, mensagemDeErro } from "../Categorias/arvore";
import { alternarNo, DETALHES, No, vaiParaUniversal } from "./produtoCategorias";

type Props = {
    erro?: string;
    /** Tipo principal escolhido (`categoria_id`): o nó mais fundo do caminho. */
    principalId: number;
    setPrincipal: (id: number) => void;
    nos: No[] | null;
    /** false quando não deu para ler o que o produto já tem: marca e detalhes ficam travados para não apagar nada. */
    extrasOk: boolean;
    extras: number[];
    setExtras: (extras: number[]) => void;
    /** Recarrega a árvore depois de criar um item aqui mesmo. */
    recarregar: () => Promise<void>;
    tentarDeNovo: () => void;
};

/**
 * "Onde aparece" como árvore: escolhe o 1º nível; se o item tem filhos, eles abrem embaixo e dá para
 * parar em qualquer nível. Cada nível tem "+ Novo" para criar ali mesmo (POST categorias/nos).
 */
export const OndeAparece = ({ erro, principalId, setPrincipal, nos, extrasOk, extras, setExtras, recarregar, tentarDeNovo }: Props) => {
    if (!nos)
        return (
            <p className="produtos__dica produtos__dica--aviso" role="alert">
                Não deu para carregar as categorias.{" "}
                <button type="button" className="produtos__link" onClick={tentarDeNovo}>Tentar de novo</button>
            </p>
        );

    // Inativo só aparece se já está escolhido (para não sumir da tela do produto).
    const visiveis = (grupo: string, pai: number | null, escolhidos: number[]) =>
        filhosDe(nos, grupo, pai).filter((n) => n.status_id === 1 || escolhidos.includes(n.id));

    const criar = async (grupo: string, titulo: string, pai: No | null) => {
        const ano = grupo === "ano" ? anoDoTexto(titulo) : {};
        if (!ano) {
            toast.error("Escreva o ano, ex.: 2019 ou 2018 a 2022.");
            return null;
        }
        try {
            const r = await criarNo({ ...corpoDoPost(grupo, { title: titulo }, pai), ...ano });
            await recarregar();
            toast.success(`${titulo.trim()} criado`);
            return r.data?.data?.id as number;
        } catch (e) {
            toast.error(mensagemDeErro(e, "Não deu para criar."));
            return null;
        }
    };

    const chip = (no: No, marcado: boolean, onClick: () => void) => (
        <button
            type="button"
            key={no.id}
            className={`onde__chip ${marcado ? "onde__chip--marcado" : ""} ${no.status_id === 2 ? "onde__chip--inativo" : ""}`}
            aria-pressed={marcado}
            onClick={onClick}
        >
            {no.title}
            {no.status_id === 2 && " (inativo)"}
        </button>
    );
    const marcar = (n: No) => setExtras(alternarNo(extras, n, nos));

    // ---- Tipo: um caminho só (o mais fundo vira o tipo principal).
    const principal = nos.find((n) => n.id === principalId);
    const trilha = principal ? caminho(principal, nos) : [];
    // Raiz sempre; escolhido um tipo, abre o nível de baixo (filhos + "Novo em"). Tipo tem no máximo 2 níveis.
    const niveisDoTipo: (number | null)[] = [null, ...(trilha[0] ? [trilha[0].id] : [])];

    // ---- Moto: vários modelos; a marca abre os modelos dela.
    const marcas = visiveis("moto", null, extras);
    const marcasAbertas = marcas.filter((m) => extras.includes(m.id));

    // Resumo no topo (Baymard, "applied filters"): o que já está marcado, com × para tirar.
    const detalhesMarcados = nos.filter((n) => DETALHES.some(([g]) => g === n.grupo) && extras.includes(n.id));
    const outrosTipos = nos.filter((n) => n.grupo === "tipo" && n.id !== principalId && extras.includes(n.id));

    return (
        <div className="onde">
            <div className="onde__resumo" aria-live="polite">
                {trilha.length ? (
                    <span className="onde__pilula onde__pilula--tipo">{trilha.map((t) => t.title).join(" › ")}</span>
                ) : (
                    <span className="onde__pilula onde__pilula--falta">Escolha o tipo de produto</span>
                )}
                {extrasOk && (
                    <>
                        {marcasAbertas.map((marca) => {
                            const modelos = visiveis("moto", marca.id, extras).filter((m) => extras.includes(m.id));
                            return (
                                <Pilula key={marca.id} onTirar={() => marcar(marca)} rotulo={`Tirar ${marca.title}`}>
                                    <b>{marca.title}</b>
                                    {modelos.length ? `: ${modelos.map((m) => m.title).join(", ")}` : " (todos os modelos)"}
                                </Pilula>
                            );
                        })}
                        {/* Sem marca/modelo o produto sai em Universal por derivação, nada é gravado (ADR 0022, decisão 8). */}
                        {vaiParaUniversal(extras, nos) && (
                            <span className="onde__pilula">Universal (automático, sem marca/modelo)</span>
                        )}
                        {detalhesMarcados.map((n) => (
                            <Pilula key={n.id} onTirar={() => marcar(n)} rotulo={`Tirar ${n.title}`}>
                                <small>{DETALHES.find(([g]) => g === n.grupo)?.[1]}:</small> {n.title}
                            </Pilula>
                        ))}
                        {outrosTipos.map((n) => (
                            <Pilula key={n.id} onTirar={() => setExtras(extras.filter((x) => x !== n.id))} rotulo={`Tirar ${n.title}`}>
                                <small>Também em:</small> {caminho(n, nos).map((c) => c.title).join(" › ")}
                            </Pilula>
                        ))}
                    </>
                )}
            </div>

            <Linha titulo="Tipo" obrigatorio erro={erro}>
                {niveisDoTipo.map((paiId, nivel) => {
                    const pai = nos.find((n) => n.id === paiId) ?? null;
                    const opcoes = visiveis("tipo", paiId, [principalId]);
                    return (
                        <div className={nivel ? "onde__sub" : undefined} key={nivel}>
                            {pai && <span className="onde__subtitulo">Dentro de {pai.title} <small>(opcional)</small></span>}
                            <Opcoes
                                itens={opcoes}
                                marcado={(no) => trilha.some((t) => t.id === no.id)}
                                chip={(no, m) =>
                                    chip(no, m, () =>
                                        // Tocar de novo no subtipo escolhido volta para o pai.
                                        setPrincipal(no.id === principalId && pai ? pai.id : no.id)
                                    )
                                }
                            >
                                <NovoItem
                                    rotulo={pai ? `Novo em ${pai.title}` : "Novo tipo"}
                                    onCriar={async (t) => {
                                        const id = await criar("tipo", t, pai);
                                        if (id) setPrincipal(id);
                                    }}
                                />
                            </Opcoes>
                        </div>
                    );
                })}
            </Linha>

            {!extrasOk ? (
                <p className="produtos__dica produtos__dica--aviso" role="alert">
                    Não deu para ler a marca e os detalhes deste produto, então eles ficam travados para não apagar nada.{" "}
                    <button type="button" className="produtos__link" onClick={tentarDeNovo}>Tentar de novo</button>
                </p>
            ) : (
                <>
                    <Linha titulo="Moto" contagem={marcasAbertas.length}>
                        <Opcoes itens={marcas} marcado={(m) => extras.includes(m.id)} chip={(m, on) => chip(m, on, () => marcar(m))}>
                            <NovoItem
                                rotulo="Nova marca"
                                onCriar={async (t) => {
                                    const id = await criar("moto", t, null);
                                    if (id) setExtras([...extras, id]);
                                }}
                            />
                        </Opcoes>
                        {marcasAbertas.map((marca) => (
                            <div className="onde__sub" key={marca.id}>
                                <span className="onde__subtitulo">Modelos {marca.title} <small>(nenhum = toda a marca)</small></span>
                                <Opcoes
                                    itens={visiveis("moto", marca.id, extras)}
                                    marcado={(m) => extras.includes(m.id)}
                                    chip={(m, on) => chip(m, on, () => marcar(m))}
                                >
                                    <NovoItem
                                        rotulo={`Novo modelo ${marca.title}`}
                                        onCriar={async (t) => {
                                            const id = await criar("moto", t, marca);
                                            if (id) setExtras([...extras.filter((x) => x !== marca.id), marca.id, id]);
                                        }}
                                    />
                                </Opcoes>
                            </div>
                        ))}
                    </Linha>

                    {/* Fechado até ter algo marcado (NN/g, progressive disclosure): quase nunca obrigatórios. */}
                    <details className="onde__mais" open={detalhesMarcados.length > 0}>
                        <summary>
                            Mais classificações <small>cilindrada, ano, acabamento, tema · opcional</small>
                        </summary>
                        {DETALHES.map(([grupo, titulo]) => (
                            <Linha key={grupo} titulo={titulo} contagem={detalhesMarcados.filter((n) => n.grupo === grupo).length}>
                                <Opcoes
                                    itens={visiveis(grupo, null, extras)}
                                    marcado={(n) => extras.includes(n.id)}
                                    chip={(n, on) => chip(n, on, () => marcar(n))}
                                >
                                    <NovoItem
                                        rotulo={grupo === "ano" ? "Novo ano (ex.: 2018 a 2022)" : `Novo(a) ${titulo.toLowerCase()}`}
                                        curto
                                        onCriar={async (t) => {
                                            const id = await criar(grupo, t, null);
                                            if (id) setExtras([...extras, id]);
                                        }}
                                    />
                                </Opcoes>
                            </Linha>
                        ))}
                        <Linha titulo="Também em" contagem={outrosTipos.length}>
                            <Opcoes
                                itens={visiveis("tipo", null, extras)
                                    .flatMap((t) => [t, ...visiveis("tipo", t.id, extras)])
                                    .filter((t) => t.id !== principalId)
                                    .map((t) => ({ ...t, title: caminho(t, nos).map((c) => c.title).join(" › ") }))}
                                marcado={(t) => extras.includes(t.id)}
                                chip={(t, on) =>
                                    chip(t, on, () => setExtras(on ? extras.filter((x) => x !== t.id) : [...extras, t.id]))
                                }
                            />
                        </Linha>
                    </details>
                </>
            )}
        </div>
    );
};

/** Grupo em linha: rótulo à esquerda (com contagem), opções à direita. */
const Linha = ({ titulo, contagem, obrigatorio, erro, children }: { titulo: string; contagem?: number; obrigatorio?: boolean; erro?: string; children: ReactNode }) => {
    const id = `onde-${titulo.replace(/\s+/g, "-").toLowerCase()}`;
    return (
        <div className="onde__linha" role="group" aria-labelledby={id} data-erro={erro ? true : undefined}>
            <div className="onde__lado" id={id}>
                {titulo}
                {obrigatorio && <small> obrigatório</small>}
                {!!contagem && <span className="onde__contagem">{contagem}</span>}
            </div>
            <div className="onde__conteudo">
                {children}
                {erro && <p className="input__error" role="alert">{erro}</p>}
            </div>
        </div>
    );
};

const LIMITE = 10;
/** Até 10 opções, todas; mais que isso, 8 + as marcadas e "+ N mais" (Baymard, truncation). */
const Opcoes = ({ itens, marcado, chip, children }: { itens: No[]; marcado: (n: No) => boolean; chip: (n: No, marcado: boolean) => ReactNode; children?: ReactNode }) => {
    const [tudo, setTudo] = useState(false);
    const corta = !tudo && itens.length > LIMITE;
    const mostrados = corta ? itens.filter((n, i) => i < 8 || marcado(n)) : itens;
    return (
        <div className="onde__opcoes">
            {mostrados.map((n) => chip(n, marcado(n)))}
            {itens.length > LIMITE && (
                <button type="button" className="onde__ver" onClick={() => setTudo(!tudo)} aria-expanded={tudo}>
                    {corta ? `+ ${itens.length - mostrados.length} mais` : "Mostrar menos"}
                </button>
            )}
            {children}
        </div>
    );
};

/** Item do resumo com × para tirar. */
const Pilula = ({ children, onTirar, rotulo }: { children: ReactNode; onTirar: () => void; rotulo: string }) => (
    <span className="onde__pilula">
        <span>{children}</span>
        <button type="button" aria-label={rotulo} title={rotulo} onClick={onTirar}>×</button>
    </span>
);

/** Chip "+ Novo" que vira um campo: Enter cria, Esc desiste. */
const NovoItem = ({ rotulo, onCriar, curto }: { rotulo: string; onCriar: (titulo: string) => Promise<void>; curto?: boolean }) => {
    const [aberto, setAberto] = useState(false);
    const [texto, setTexto] = useState("");
    const [salvando, setSalvando] = useState(false);

    const enviar = async () => {
        if (!texto.trim() || salvando) return;
        setSalvando(true);
        await onCriar(texto);
        setSalvando(false);
        setTexto("");
        setAberto(false);
    };
    const tecla = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === "Enter") {
            e.preventDefault();
            enviar();
        }
        if (e.key === "Escape") setAberto(false);
    };

    if (!aberto)
        return (
            <button type="button" className="onde__ver" aria-label={rotulo} title={rotulo} onClick={() => setAberto(true)}>
                + {curto ? "Novo" : rotulo}
            </button>
        );
    return (
        <span className="onde__novo">
            <input
                autoFocus
                aria-label={rotulo}
                placeholder={rotulo}
                value={texto}
                disabled={salvando}
                onChange={(e) => setTexto(e.target.value)}
                onKeyDown={tecla}
            />
            <button type="button" onClick={enviar} disabled={salvando || !texto.trim()}>Criar</button>
            <button type="button" aria-label="Cancelar" onClick={() => setAberto(false)}>×</button>
        </span>
    );
};
