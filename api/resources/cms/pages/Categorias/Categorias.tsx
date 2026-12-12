import { Content, Uploader } from "@cms/components";
import { Breadcrumb, BreadcrumbItem } from "@cms/components/Breadcrumb/Breadcrumb";
import { useSession } from "@cms/hooks";
import api from "@cms/api";
import { Button, Tag, TextInput } from "@components";
import { useCallback, useEffect, useRef, useState } from "react";
import { useForm } from "react-hook-form";
import { Link } from "react-router-dom";
import Swal from "sweetalert2";
import { toast } from "react-toastify";
import {
    apagarNo,
    atualizarNo,
    avisoDeVinculo,
    caminho,
    corpoDoPost,
    corpoDoPut,
    criarNo,
    desvincularSegmento,
    destinosDeMover,
    filhosDe,
    Grupo,
    grupoDe,
    GRUPOS,
    idsDaBusca,
    lerNosAdmin,
    lerProdutosDoNo,
    mensagemDeErro,
    NoAdmin,
    podeTerFilho,
    reordenar,
    Segmento,
    vincularSegmento,
} from "./arvore";
import "./Categorias.sass";

type Painel = { modo: "editar"; id: number } | { modo: "novo"; grupo: string; paiId: number | null } | null;
type Campos = { title: string; hex: string; ano_inicio: string; ano_fim: string; foto_id: number; ativo: boolean };

const nomeDoNovo = (g: Grupo, pai: NoAdmin | null | undefined) =>
    pai ? `Novo ${g.filho} em ${pai.title}` : `Novo ${g.item}`;

export const Categorias = () => {
    const editavel = useSession().hasPermission(["edit categorias"]);
    const [nos, setNos] = useState<NoAdmin[] | null>(null);
    const [falhou, setFalhou] = useState(false);
    const [segmentos, setSegmentos] = useState<Segmento[]>([]);
    const [abertos, setAbertos] = useState<Set<string>>(new Set(["g:tipo", "g:moto"]));
    const [busca, setBusca] = useState("");
    const [painel, setPainel] = useState<Painel>(null);
    const painelRef = useRef<HTMLElement>(null);

    const carregar = useCallback(async () => {
        try {
            setNos(await lerNosAdmin());
            setFalhou(false);
        } catch (e) {
            setFalhou(true);
        }
    }, []);

    useEffect(() => {
        carregar();
        api.get("segmentos").then((r) => setSegmentos(r.data?.data ?? r.data ?? [])).catch(() => {});
    }, [carregar]);

    const abrir = (p: Painel) => {
        setPainel(p);
        // No celular o painel fica embaixo da árvore: leva até ele.
        setTimeout(() => {
            if (window.matchMedia("(max-width: 900px)").matches)
                painelRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
        });
    };

    const alternar = (chave: string) =>
        setAbertos((a) => {
            const novo = new Set(a);
            novo.has(chave) ? novo.delete(chave) : novo.add(chave);
            return novo;
        });

    const filtro = nos ? idsDaBusca(nos, busca) : null;
    const selecionado = painel?.modo === "editar" ? nos?.find((n) => n.id === painel.id) : undefined;

    const linha = (no: NoAdmin): JSX.Element | null => {
        if (filtro && !filtro.has(no.id)) return null;
        const filhos = filhosDe(nos!, no.grupo, no.id);
        const aberto = !!filtro || abertos.has(`n:${no.id}`);
        const g = grupoDe(no.grupo);
        const n = no.visibilidade?.produtos ?? 0;
        return (
            <li key={no.id}>
                <div className={`cat__no ${selecionado?.id === no.id ? "cat__no--atual" : ""} ${no.status_id === 2 ? "cat__no--inativo" : ""}`}>
                    {filhos.length > 0 ? (
                        <button
                            type="button"
                            className="cat__seta"
                            aria-expanded={aberto}
                            aria-label={`${aberto ? "Fechar" : "Abrir"} ${no.title}`}
                            onClick={() => alternar(`n:${no.id}`)}
                        >
                            {aberto ? "▾" : "▸"}
                        </button>
                    ) : (
                        <span className="cat__seta" aria-hidden />
                    )}
                    <button
                        type="button"
                        className="cat__nome"
                        aria-current={selecionado?.id === no.id ? "true" : undefined}
                        onClick={() => abrir({ modo: "editar", id: no.id })}
                    >
                        {no.grupo === "cor" && no.metadata?.hex && (
                            <i className="cat__cor" style={{ background: no.metadata.hex }} />
                        )}
                        <span>{no.title}</span>
                        {no.status_id === 2 && <span className="cat__etiqueta">inativo</span>}
                        {n > 0 && <span className="cat__conta" title={`${n} produto${n === 1 ? "" : "s"} ativo${n === 1 ? "" : "s"}`}>{n}</span>}
                    </button>
                    {editavel && podeTerFilho(no, nos!) && (
                        <button
                            type="button"
                            className="cat__mais"
                            aria-label={nomeDoNovo(g, no)}
                            title={nomeDoNovo(g, no)}
                            onClick={() => abrir({ modo: "novo", grupo: no.grupo, paiId: no.id })}
                        >
                            +
                        </button>
                    )}
                </div>
                {aberto && filhos.length > 0 && <ul className="cat__filhos">{filhos.map(linha)}</ul>}
            </li>
        );
    };

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Categorias</BreadcrumbItem>
            </Breadcrumb>
            <h2 className="title">Categorias</h2>

            {falhou && (
                <div className="cat__aviso" role="alert">
                    Não deu para carregar as categorias. <button type="button" onClick={carregar}>Tentar de novo</button>
                </div>
            )}
            {!nos && !falhou && <p role="status">Carregando...</p>}

            {nos && (
                <div className="cat">
                    <nav className="cat__arvore" aria-label="Categorias">
                        <input
                            type="search"
                            className="cat__busca"
                            placeholder="Procurar categoria"
                            aria-label="Procurar categoria"
                            value={busca}
                            onChange={(e) => setBusca(e.target.value)}
                        />
                        {GRUPOS.map((g) => {
                            const raiz = filhosDe(nos, g.grupo, null);
                            const visiveis = raiz.filter((n) => !filtro || filtro.has(n.id));
                            if (filtro && !visiveis.length) return null;
                            const aberto = !!filtro || abertos.has(`g:${g.grupo}`);
                            return (
                                <section key={g.grupo} className="cat__grupo">
                                    <div className="cat__grupo-topo">
                                        <button
                                            type="button"
                                            className="cat__grupo-nome"
                                            aria-expanded={aberto}
                                            onClick={() => alternar(`g:${g.grupo}`)}
                                        >
                                            <span aria-hidden>{aberto ? "▾" : "▸"}</span> {g.titulo}
                                        </button>
                                        {editavel && (
                                            <button
                                                type="button"
                                                className="cat__mais"
                                                aria-label={nomeDoNovo(g, null)}
                                                title={nomeDoNovo(g, null)}
                                                onClick={() => abrir({ modo: "novo", grupo: g.grupo, paiId: null })}
                                            >
                                                +
                                            </button>
                                        )}
                                    </div>
                                    {aberto && <ul className="cat__lista">{visiveis.map(linha)}</ul>}
                                </section>
                            );
                        })}
                        {filtro && filtro.size === 0 && <p className="cat__vazio">Nada com “{busca}”.</p>}
                    </nav>

                    <section className="cat__painel" ref={painelRef} aria-live="polite">
                        {painel?.modo === "novo" && (
                            <Formulario
                                key={`novo-${painel.grupo}-${painel.paiId}`}
                                nos={nos}
                                grupo={painel.grupo}
                                pai={nos.find((n) => n.id === painel.paiId) ?? null}
                                onCancelar={() => setPainel(null)}
                                onSalvo={async (id) => {
                                    await carregar();
                                    if (painel.paiId) setAbertos((a) => new Set(a).add(`n:${painel.paiId}`));
                                    setAbertos((a) => new Set(a).add(`g:${painel.grupo}`));
                                    setPainel(id ? { modo: "editar", id } : null);
                                }}
                            />
                        )}
                        {selecionado && (
                            <Detalhe
                                key={selecionado.id}
                                no={selecionado}
                                nos={nos}
                                segmentos={segmentos}
                                editavel={editavel}
                                recarregar={carregar}
                                abrir={abrir}
                                abrirPai={(id) => setAbertos((a) => new Set(a).add(`n:${id}`))}
                                onApagado={async () => {
                                    setPainel(null);
                                    await carregar();
                                }}
                            />
                        )}
                        {!painel && (
                            <p className="cat__vazio">Escolha uma categoria para editar ou ver os produtos dela.</p>
                        )}
                    </section>
                </div>
            )}
        </Content>
    );
};

/** Nome + o que o grupo pede (cor, anos, foto do tipo). Serve para criar e para editar. */
const Formulario = ({
    nos,
    grupo,
    pai,
    no,
    onCancelar,
    onSalvo,
}: {
    nos: NoAdmin[];
    grupo: string;
    pai?: NoAdmin | null;
    no?: NoAdmin;
    onCancelar?: () => void;
    onSalvo: (id?: number) => void;
}) => {
    const g = grupoDe(grupo);
    const { register, handleSubmit, setValue, watch, setError, formState: { errors, isSubmitting, isDirty } } = useForm<Campos>({
        defaultValues: {
            title: no?.title ?? "",
            hex: no?.metadata?.hex ?? "#000000",
            ano_inicio: String(no?.metadata?.ano_inicio ?? ""),
            ano_fim: String(no?.metadata?.ano_fim ?? ""),
            foto_id: no?.foto?.id ?? 0,
            ativo: (no?.status_id ?? 1) === 1,
        },
    });

    const salvar = async (c: Campos) => {
        if (!c.title.trim()) return setError("title", { message: "Escreva o nome." });
        if (grupo === "ano" && !c.ano_inicio && !c.ano_fim) return setError("ano_inicio", { message: "Diga pelo menos um dos anos." });
        try {
            const foto = grupo === "tipo" && Number(c.foto_id) ? { foto_id: Number(c.foto_id) } : {};
            if (no) {
                await atualizarNo(no.id, corpoDoPut(no, {
                    title: c.title.trim(),
                    status_id: c.ativo ? 1 : 2,
                    ...(grupo === "cor" ? { hex: c.hex } : {}),
                    ...(grupo === "ano" ? { ano_inicio: c.ano_inicio ? Number(c.ano_inicio) : null, ano_fim: c.ano_fim ? Number(c.ano_fim) : null } : {}),
                    ...foto,
                }));
                toast.success("Salvo");
                onSalvo(no.id);
            } else {
                const r = await criarNo({ ...corpoDoPost(grupo, c, pai), ...foto });
                toast.success(`${c.title.trim()} criado`);
                onSalvo(r.data?.data?.id);
            }
        } catch (e) {
            const campos = Object.entries((e as any)?.response?.data?.errors ?? {}) as [keyof Campos, string[]][];
            campos.forEach(([campo, msgs]) => setError(campo in ({ title: 1, hex: 1, ano_inicio: 1, ano_fim: 1 }) ? campo : "title", { message: msgs[0] }));
            if (!campos.length) toast.error(mensagemDeErro(e, "Não deu para salvar."));
        }
    };

    return (
        <form className="cat__form" onSubmit={handleSubmit(salvar)} noValidate>
            {!no && (
                <>
                    <p className="cat__caminho">{[g.titulo, ...(pai ? caminho(pai, nos).map((n) => n.title) : [])].join(" › ")}</p>
                    <h3 className="cat__titulo">{nomeDoNovo(g, pai)}</h3>
                </>
            )}
            <TextInput name="title" label="Nome" register={register} errorMessage={errors.title?.message} />
            {grupo === "cor" && (
                <label className="cat__campo">
                    <span className="input__label">Tom</span>
                    <input type="color" {...register("hex")} />
                </label>
            )}
            {grupo === "ano" && (
                <div className="cat__anos">
                    <TextInput type="number" name="ano_inicio" label="Do ano" register={register} errorMessage={errors.ano_inicio?.message} />
                    <TextInput type="number" name="ano_fim" label="Até o ano" register={register} errorMessage={errors.ano_fim?.message} />
                </div>
            )}
            {grupo === "tipo" && (
                <div className="cat__foto">
                    <span className="input__label">Foto (opcional)</span>
                    <Uploader
                        name="foto_id"
                        id={watch("foto_id")}
                        imageUrl={no?.foto?.url ?? null}
                        maxWidth={140}
                        aspectRatio={18 / 17}
                        setValue={(n: any, v: any) => setValue(n, v, { shouldDirty: true })}
                        options={{ width: 180, height: 170, namespace: "categorias", style: "fit" }}
                    />
                </div>
            )}
            {no && (
                <label className="cat__ativo">
                    <input type="checkbox" {...register("ativo")} /> Ativa (aparece na loja)
                </label>
            )}
            <div className="cat__botoes">
                {onCancelar && (
                    <Button type="button" style="default" onClick={onCancelar}>
                        Cancelar
                    </Button>
                )}
                <Button type="submit" loading={isSubmitting} disabled={!!no && !isDirty}>
                    {no ? "Salvar" : "Criar"}
                </Button>
            </div>
        </form>
    );
};

const Detalhe = ({
    no,
    nos,
    segmentos,
    editavel,
    recarregar,
    abrir,
    abrirPai,
    onApagado,
}: {
    no: NoAdmin;
    nos: NoAdmin[];
    segmentos: Segmento[];
    editavel: boolean;
    recarregar: () => Promise<void>;
    abrir: (p: Painel) => void;
    abrirPai: (id: number) => void;
    onApagado: () => void;
}) => {
    const g = grupoDe(no.grupo);
    const filhos = filhosDe(nos, no.grupo, no.id);
    const irmaos = filhosDe(nos, no.grupo, no.parent_id);
    const posicao = irmaos.findIndex((n) => n.id === no.id);
    const [produtos, setProdutos] = useState<{ records: any[]; total_items: number } | null>(null);

    useEffect(() => {
        lerProdutosDoNo(no.id).then(setProdutos).catch(() => setProdutos({ records: [], total_items: 0 }));
    }, [no.id]);

    const executar = async (acao: () => Promise<any>, erro: string, sucesso?: string) => {
        try {
            const r = await acao();
            toast.success(sucesso ?? r?.data?.message ?? "Salvo");
            await recarregar();
        } catch (e) {
            toast.error(mensagemDeErro(e, erro));
        }
    };

    const mover = (direcao: -1 | 1) =>
        executar(async () => {
            for (const { id, ordem } of reordenar(irmaos, no.id, direcao))
                await atualizarNo(id, corpoDoPut(irmaos.find((n) => n.id === id)!, { ordem }));
        }, "Não deu para reordenar.", "Ordem salva");

    const destinos = destinosDeMover(no, nos);
    const moverPara = async (valor: string) => {
        const destino = destinos.find((d) => String(d.id) === valor);
        if (!destino) return;
        const ok = await Swal.fire({
            titleText: `Mover "${no.title}" para ${destino.id ? destino.rotulo : "o 1º nível"}?`,
            text: total ? `Os ${total} produtos vão junto.` : undefined,
            icon: "question",
            showCancelButton: true,
            confirmButtonText: "Sim, mover",
            cancelButtonText: "Cancelar",
        });
        if (!ok.isConfirmed) return;
        // `parent_id: null` precisa ir no corpo (null = 1º nível); o corpoDoPut descarta nulos.
        await executar(() => atualizarNo(no.id, { ...corpoDoPut(no), parent_id: destino.id }), "Não deu para mover.", "Movido");
        if (destino.id) abrirPai(destino.id);
    };

    const vincular = async () => {
        const livres = segmentos.filter((s) => !no.segmento_ids?.includes(s.id));
        if (!livres.length) return void toast.info("Não há outro grupo de clientes para vincular.");
        const escolha = await Swal.fire({
            titleText: `Exclusivo: ${no.title}`,
            input: "select",
            inputOptions: Object.fromEntries(livres.map((s) => [s.id, s.nome])),
            inputPlaceholder: "Escolha o grupo de clientes",
            showCancelButton: true,
            confirmButtonText: "Continuar",
            cancelButtonText: "Cancelar",
            inputValidator: (v) => (v ? null : "Escolha um grupo."),
        });
        if (!escolha.isConfirmed) return;
        const segmento = livres.find((s) => String(s.id) === escolha.value)!;
        const ok = await Swal.fire({
            title: "Confirmar exclusividade",
            text: avisoDeVinculo(no, segmento),
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, vincular",
            cancelButtonText: "Cancelar",
        });
        if (ok.isConfirmed) await executar(() => vincularSegmento(segmento.id, no.id), "Não deu para vincular.");
    };

    const desvincular = async (s: Segmento) => {
        const ok = await Swal.fire({
            titleText: `Tirar a exclusividade de ${s.nome}?`,
            text: `Os produtos de "${no.title}" voltam a aparecer para todos (os vinculados à mão ficam).`,
            icon: "question",
            showCancelButton: true,
            confirmButtonText: "Sim, tirar",
            cancelButtonText: "Cancelar",
        });
        if (ok.isConfirmed) await executar(() => desvincularSegmento(s.id, no.id), "Não deu para desvincular.");
    };

    const total = produtos?.total_items ?? 0;
    const ativos = no.visibilidade?.produtos ?? 0;
    const trava = filhos.length
        ? `Tem ${filhos.length} ${filhos.length === 1 ? g.filho : `${g.filho}s`} dentro. Apague ${filhos.length === 1 ? "ele" : "eles"} antes.`
        : total
        ? `Tem ${total} produto${total === 1 ? "" : "s"}. Mova os produtos antes.`
        : null;

    const apagar = async () => {
        const r = await Swal.fire({
            titleText: `Apagar "${no.title}"?`,
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, apagar",
            confirmButtonColor: "#e55353",
            cancelButtonText: "Cancelar",
        });
        if (!r.isConfirmed) return;
        try {
            await apagarNo(no.id);
            toast.success("Apagado");
            onApagado();
        } catch (e) {
            toast.error(mensagemDeErro(e, "Não deu para apagar."));
        }
    };

    return (
        <div className="cat__detalhe">
            <p className="cat__caminho">{[g.titulo, ...caminho(no, nos).slice(0, -1).map((n) => n.title)].join(" › ")}</p>
            <div className="cat__cabeca">
                <h3 className="cat__titulo">{no.title}</h3>
                {no.status_id === 2 && <Tag style="warning">Inativa</Tag>}
                {no.visibilidade?.motivo && <Tag style="info">{no.visibilidade.motivo}</Tag>}
            </div>

            {editavel ? (
                <Formulario
                    key={JSON.stringify([no.title, no.status_id, no.metadata, no.foto?.id])}
                    nos={nos}
                    grupo={no.grupo}
                    no={no}
                    onSalvo={() => recarregar()}
                />
            ) : null}

            {editavel && (
                <div className="cat__bloco cat__bloco--linha">
                    <span className="input__label">Posição</span>
                    <button type="button" className="cat__acao" disabled={posicao <= 0} onClick={() => mover(-1)}>↑ Subir</button>
                    <button type="button" className="cat__acao" disabled={posicao >= irmaos.length - 1} onClick={() => mover(1)}>↓ Descer</button>
                    {destinos.length > 0 && (
                        <select
                            className="cat__mover"
                            aria-label={`Mover ${no.title} para`}
                            value=""
                            onChange={(e) => moverPara(e.target.value)}
                        >
                            <option value="" disabled>Mover para…</option>
                            {destinos.map((d) => (
                                <option key={String(d.id)} value={String(d.id)}>{d.rotulo}</option>
                            ))}
                        </select>
                    )}
                    {podeTerFilho(no, nos) && (
                        <button type="button" className="cat__acao" onClick={() => abrir({ modo: "novo", grupo: no.grupo, paiId: no.id })}>
                            + {g.filho}
                        </button>
                    )}
                </div>
            )}

            <div className="cat__bloco">
                <span className="input__label">Exclusivo para</span>
                <div className="cat__chips">
                    {(no.segmento_ids ?? []).map((id) => {
                        const s = segmentos.find((x) => x.id === id);
                        return s && (
                            <button key={id} type="button" className="cat__chip" disabled={!editavel} aria-label={`Tirar a exclusividade de ${s.nome}`} onClick={() => desvincular(s)}>
                                {s.nome} ×
                            </button>
                        );
                    })}
                    {!no.segmento_ids?.length && <span className="cat__mudo">Todos os clientes</span>}
                    {editavel && <button type="button" className="cat__acao" onClick={vincular}>+ grupo</button>}
                </div>
            </div>

            <div className="cat__bloco">
                <span className="input__label">
                    Produtos{" "}
                    {produtos && total > 0 && <small className="cat__mudo">{ativos} ativos · {total} no total</small>}
                </span>
                {!produtos && <p className="cat__mudo">Carregando...</p>}
                {produtos && !produtos.records.length && <p className="cat__mudo">Nenhum produto aqui ainda.</p>}
                {produtos && produtos.records.length > 0 && (
                    <ul className="cat__produtos">
                        {produtos.records.map((p) => (
                            <li key={p.id}>
                                <Link to={`/produtos/cadastro/${p.id}`}>
                                    {p.fotos?.[0]?.thumb_url ? <img src={p.fotos[0].thumb_url} alt="" /> : <span className="cat__sem-foto" />}
                                    <span>{p.title}</span>
                                    {p.status_id === 2 && <span className="cat__etiqueta">inativo</span>}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                {produtos && total > produtos.records.length && (
                    <p className="cat__mudo">Mostrando {produtos.records.length} de {total}. Use o filtro de categoria na lista de produtos para ver todos.</p>
                )}
            </div>

            {editavel && (
                <div className="cat__bloco cat__perigo">
                    <button type="button" className="cat__apagar" disabled={!!trava} onClick={apagar}>
                        Apagar {g.filho && no.parent_id ? g.filho : g.item}
                    </button>
                    {trava && <span className="cat__mudo">{trava}</span>}
                </div>
            )}
        </div>
    );
};
