import { KeyboardEvent, useState } from "react";
import { toast } from "react-toastify";
import { anoDoTexto, caminho, corpoDoPost, criarNo, filhosDe, mensagemDeErro } from "../Categorias/arvore";
import { alternarNo, DETALHES, No } from "./produtoCategorias";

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
            className={`produtos__chip ${marcado ? "produtos__chip--marcado" : ""} ${no.status_id === 2 ? "produtos__chip--inativo" : ""}`}
            aria-pressed={marcado}
            onClick={onClick}
        >
            {no.title}
            {no.status_id === 2 && " (inativo)"}
        </button>
    );

    // ---- Tipo: um caminho só (o mais fundo vira o tipo principal).
    const principal = nos.find((n) => n.id === principalId);
    const trilha = principal ? caminho(principal, nos) : [];
    // Raiz sempre; escolhido um tipo, abre o nível de baixo (filhos + "Novo em"). Tipo tem no máximo 2 níveis.
    const niveisDoTipo: (number | null)[] = [null, ...(trilha[0] ? [trilha[0].id] : [])];

    // ---- Moto: vários modelos; a marca abre os modelos dela.
    const marcas = visiveis("moto", null, extras);
    const marcasAbertas = marcas.filter((m) => extras.includes(m.id));

    return (
        <div className="onde">
            <fieldset className="onde__grupo" data-erro={erro ? true : undefined}>
                <legend>Tipo de produto</legend>
                {niveisDoTipo.map((paiId, nivel) => {
                    const pai = nos.find((n) => n.id === paiId) ?? null;
                    const opcoes = visiveis("tipo", paiId, [principalId]);
                    return (
                        <div className="onde__nivel" key={nivel}>
                            {pai && <span className="onde__rotulo">Dentro de {pai.title} <small>(opcional)</small></span>}
                            <div className="produtos__cores">
                                {opcoes.map((no) =>
                                    chip(no, trilha.some((t) => t.id === no.id), () =>
                                        // Tocar de novo no subtipo escolhido volta para o pai.
                                        setPrincipal(no.id === principalId && pai ? pai.id : no.id)
                                    )
                                )}
                                <NovoItem
                                    rotulo={pai ? `Novo em ${pai.title}` : "Novo tipo"}
                                    onCriar={async (t) => {
                                        const id = await criar("tipo", t, pai);
                                        if (id) setPrincipal(id);
                                    }}
                                />
                            </div>
                        </div>
                    );
                })}
                {erro && <p className="input__error" role="alert">{erro}</p>}
            </fieldset>

            {!extrasOk ? (
                <p className="produtos__dica produtos__dica--aviso" role="alert">
                    Não deu para ler a marca e os detalhes deste produto, então eles ficam travados para não apagar nada.{" "}
                    <button type="button" className="produtos__link" onClick={tentarDeNovo}>Tentar de novo</button>
                </p>
            ) : (
                <>
                    <fieldset className="onde__grupo">
                        <legend>Marca e modelo</legend>
                        <div className="produtos__cores">
                            {marcas.map((m) => chip(m, extras.includes(m.id), () => setExtras(alternarNo(extras, m, nos))))}
                            <NovoItem
                                rotulo="Nova marca"
                                onCriar={async (t) => {
                                    const id = await criar("moto", t, null);
                                    if (id) setExtras([...extras, id]);
                                }}
                            />
                        </div>
                        {marcasAbertas.map((marca) => (
                            <div className="onde__nivel" key={marca.id}>
                                <span className="onde__rotulo">Modelos {marca.title} <small>(sem modelo = toda a marca)</small></span>
                                <div className="produtos__cores">
                                    {visiveis("moto", marca.id, extras).map((m) =>
                                        chip(m, extras.includes(m.id), () => setExtras(alternarNo(extras, m, nos)))
                                    )}
                                    <NovoItem
                                        rotulo={`Novo modelo ${marca.title}`}
                                        onCriar={async (t) => {
                                            const id = await criar("moto", t, marca);
                                            if (id) setExtras([...extras.filter((x) => x !== marca.id), marca.id, id]);
                                        }}
                                    />
                                </div>
                            </div>
                        ))}
                    </fieldset>

                    {/* Fechado até ter algo marcado: são muitos chips e quase nunca obrigatórios. */}
                    <details
                        className="produtos__avancado onde__detalhes"
                        open={nos.some((n) => DETALHES.some(([g]) => g === n.grupo) && extras.includes(n.id))}
                    >
                        <summary>Detalhes: cilindrada, ano, acabamento, tema <small>(opcional)</small></summary>
                        {DETALHES.map(([grupo, titulo]) => (
                            <div className="onde__nivel onde__nivel--linha" key={grupo}>
                                <span className="onde__rotulo">{titulo}</span>
                                <div className="produtos__cores">
                                    {visiveis(grupo, null, extras).map((n) =>
                                        chip(n, extras.includes(n.id), () => setExtras(alternarNo(extras, n, nos)))
                                    )}
                                    <NovoItem
                                        rotulo={grupo === "ano" ? "Novo ano (ex.: 2018 a 2022)" : `Novo(a) ${titulo.toLowerCase()}`}
                                        curto
                                        onCriar={async (t) => {
                                            const id = await criar(grupo, t, null);
                                            if (id) setExtras([...extras, id]);
                                        }}
                                    />
                                </div>
                            </div>
                        ))}
                    </details>

                    <details
                        className="produtos__avancado"
                        open={nos.some((n) => n.grupo === "tipo" && n.id !== principalId && extras.includes(n.id))}
                    >
                        <summary>Aparece também em outro tipo</summary>
                        <div className="produtos__cores">
                            {visiveis("tipo", null, extras)
                                .flatMap((t) => [t, ...visiveis("tipo", t.id, extras)])
                                .filter((t) => t.id !== principalId)
                                .map((t) =>
                                    chip({ ...t, title: caminho(t, nos).map((c) => c.title).join(" › ") }, extras.includes(t.id), () =>
                                        setExtras(extras.includes(t.id) ? extras.filter((x) => x !== t.id) : [...extras, t.id])
                                    )
                                )}
                        </div>
                    </details>
                </>
            )}
        </div>
    );
};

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
            <button type="button" className="produtos__chip produtos__chip--novo" aria-label={rotulo} title={rotulo} onClick={() => setAberto(true)}>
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
