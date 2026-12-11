import { Content } from "@cms/components";
import { useSession } from "@cms/hooks";
import {
    Breadcrumb,
    BreadcrumbItem,
} from "@cms/components/Breadcrumb/Breadcrumb";
import api from "@cms/api";
import { Tag } from "@components";
import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import Swal from "sweetalert2";
import { toast } from "react-toastify";
import {
    apagarNo,
    atualizarNo,
    avisoDeVinculo,
    corpoDoPost,
    corpoDoPut,
    criarNo,
    desvincularSegmento,
    lerNosAdmin,
    mensagemDeErro,
    montarArvore,
    NoAdmin,
    reordenar,
    Segmento,
    vincularSegmento,
} from "./catalogo";
import "./Catalogo.sass";

type Dados = { title: string; hex?: string; ano_inicio?: string; ano_fim?: string };

/** Pede título (e cor/ano quando o grupo precisa) numa janela; null se cancelar. */
async function pedirDados(titulo: string, grupo: string, no?: NoAdmin): Promise<Dados | null> {
    const campo = (id: string, rotulo: string, valor = "", tipo = "text") =>
        `<label class="catalogo__campo">${rotulo}<input id="${id}" class="swal2-input" type="${tipo}" value="${valor}"></label>`;
    const resposta = await Swal.fire({
        titleText: titulo,
        html:
            campo("cat-title", "Nome", (no?.title ?? "").replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;").replace(/>/g, "&gt;")) +
            (grupo === "cor" ? campo("cat-hex", "Cor", no?.metadata?.hex ?? "#000000", "color") : "") +
            (grupo === "ano"
                ? campo("cat-ini", "Do ano", String(no?.metadata?.ano_inicio ?? ""), "number") +
                  campo("cat-fim", "Até o ano", String(no?.metadata?.ano_fim ?? ""), "number")
                : ""),
        showCancelButton: true,
        confirmButtonText: "Salvar",
        cancelButtonText: "Cancelar",
        preConfirm: () => {
            const v = (id: string) => (document.getElementById(id) as HTMLInputElement | null)?.value ?? "";
            if (!v("cat-title").trim()) {
                Swal.showValidationMessage("Escreva o nome.");
                return false;
            }
            return { title: v("cat-title"), hex: v("cat-hex"), ano_inicio: v("cat-ini"), ano_fim: v("cat-fim") };
        },
    });
    return resposta.isConfirmed ? (resposta.value as Dados) : null;
}

export const CatalogoArvore = () => {
    // A rota é `list categorias`: sem `edit categorias` a tela só mostra.
    const editavel = useSession().hasPermission(["edit categorias"]);
    const [nos, setNos] = useState<NoAdmin[] | null>(null);
    const [segmentos, setSegmentos] = useState<Segmento[]>([]);
    const [arvoreCliente, setArvoreCliente] = useState<any[]>([]);
    const [falhou, setFalhou] = useState(false);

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
        api.get("segmentos").then((r) => setSegmentos(r.data ?? [])).catch(() => {});
        api.get("categorias/arvores").then((r) => setArvoreCliente(r.data?.data ?? [])).catch(() => {});
    }, [carregar]);

    // Toda escrita: avisa o resultado (ou o 422 do contrato) e recarrega.
    const executar = async (acao: () => Promise<any>, erroPadrao: string, sucesso?: string) => {
        try {
            const resposta = await acao();
            toast.success(sucesso ?? resposta?.data?.message ?? "Salvo");
            await carregar();
        } catch (e) {
            toast.error(mensagemDeErro(e, erroPadrao));
        }
    };

    const adicionar = async (grupo: string, rotulo: string, pai?: NoAdmin) => {
        const dados = await pedirDados(`Novo: ${rotulo}`, grupo);
        if (dados) await executar(() => criarNo(corpoDoPost(grupo, dados, pai)), "Não deu para criar.");
    };

    const editar = async (no: NoAdmin) => {
        const dados = await pedirDados("Editar", no.grupo, no);
        if (!dados) return;
        const extra = no.grupo === "cor" ? { hex: dados.hex } : no.grupo === "ano"
            ? {
                  ano_inicio: dados.ano_inicio ? Number(dados.ano_inicio) : null,
                  ano_fim: dados.ano_fim ? Number(dados.ano_fim) : null,
              }
            : {};
        await executar(() => atualizarNo(no.id, corpoDoPut(no, { title: dados.title.trim(), ...extra })), "Não deu para salvar.");
    };

    const alternar = (no: NoAdmin) =>
        executar(() => atualizarNo(no.id, corpoDoPut(no, { status_id: no.status_id === 1 ? 2 : 1 })), "Não deu para mudar a situação.");

    const mover = async (irmaos: NoAdmin[], no: NoAdmin, direcao: -1 | 1) => {
        const mudancas = reordenar(irmaos, no.id, direcao);
        if (!mudancas.length) return;
        await executar(
            async () => {
                for (const { id, ordem } of mudancas)
                    await atualizarNo(id, corpoDoPut(irmaos.find((n) => n.id === id)!, { ordem }));
            },
            "Não deu para reordenar.",
            "Ordem salva"
        );
    };

    const apagar = async (no: NoAdmin) => {
        const r = await Swal.fire({
            titleText: `Apagar "${no.title}"?`,
            text: "Só dá para apagar se não houver produtos nem itens filhos ligados.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Sim, apagar",
            confirmButtonColor: "#e55353",
            cancelButtonText: "Cancelar",
        });
        // A trava 422 do contrato (produtos/filhos) volta como mensagem e nada é apagado.
        if (r.isConfirmed) await executar(() => apagarNo(no.id), "Não deu para apagar.");
    };

    const vincular = async (no: NoAdmin) => {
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

    const desvincular = async (no: NoAdmin, segmento: Segmento) => {
        const ok = await Swal.fire({
            titleText: `Tirar a exclusividade de ${segmento.nome}?`,
            text: `Os produtos de "${no.title}" voltam a aparecer para todos (os vinculados à mão ficam).`,
            icon: "question",
            showCancelButton: true,
            confirmButtonText: "Sim, tirar",
            cancelButtonText: "Cancelar",
        });
        if (ok.isConfirmed) await executar(() => desvincularSegmento(segmento.id, no.id), "Não deu para desvincular.");
    };

    const linha = (no: NoAdmin, irmaos: NoAdmin[]) => {
        const v = no.visibilidade;
        return (
            <li key={no.id} className={`catalogo__linha ${no.status_id === 2 ? "catalogo__linha--inativo" : ""}`}>
                <span className="catalogo__nome">
                    {no.grupo === "cor" && no.metadata?.hex && (
                        <i className="catalogo__cor" style={{ background: no.metadata.hex }} />
                    )}
                    {no.title}
                </span>
                {no.status_id === 2 && <Tag style="warning">Inativo</Tag>}
                {!!v?.produtos && <small>{v.produtos} produto{v.produtos === 1 ? "" : "s"}</small>}
                {no.segmento_ids?.map((id) => {
                    const s = segmentos.find((seg) => seg.id === id);
                    return s && (
                        <button key={id} type="button" className="catalogo__chip" disabled={!editavel} title="Tirar a exclusividade" onClick={() => desvincular(no, s)}>
                            Exclusivo: {s.nome} ×
                        </button>
                    );
                })}
                {editavel && <span className="catalogo__acoes">
                    <button type="button" aria-label={`Subir ${no.title}`} onClick={() => mover(irmaos, no, -1)}>↑</button>
                    <button type="button" aria-label={`Descer ${no.title}`} onClick={() => mover(irmaos, no, 1)}>↓</button>
                    <button type="button" aria-label={`Editar ${no.title}`} onClick={() => editar(no)}>Editar</button>
                    <button type="button" aria-label={`${no.status_id === 1 ? "Desativar" : "Ativar"} ${no.title}`} onClick={() => alternar(no)}>{no.status_id === 1 ? "Desativar" : "Ativar"}</button>
                    <button type="button" aria-label={`Exclusivo para… ${no.title}`} onClick={() => vincular(no)}>Exclusivo para…</button>
                    <button type="button" className="catalogo__perigo" aria-label={`Apagar ${no.title}`} onClick={() => apagar(no)}>Apagar</button>
                </span>}
            </li>
        );
    };

    const arvore = nos ? montarArvore(nos) : null;
    const doTipo = (id: number) => arvoreCliente.find((t) => t.id === id);

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Catálogo</BreadcrumbItem>
            </Breadcrumb>

            <h2 className="title">Catálogo</h2>
            <p className="produtos__dica">
                Tipos, marcas, modelos e detalhes que o cliente usa para achar os produtos. O que você
                cadastrar aqui aparece em &quot;Onde aparece&quot; no cadastro do produto.
            </p>

            {falhou && <p className="produtos__dica produtos__dica--aviso">Não deu para carregar. Recarregue a página.</p>}
            {!nos && !falhou && <p className="produtos__dica">Carregando...</p>}

            {arvore && (
                <div className="catalogo">
                    <section className="catalogo__secao">
                        <h3 className="produtos__subtitulo">Tipos de produto</h3>
                        <p className="produtos__dica">
                            Criar, renomear e reordenar tipos é em <Link to="/categorias/listagem">Categorias</Link>.
                            Abaixo, o que o cliente vê dentro de cada tipo.
                        </p>
                        <ul className="catalogo__lista">
                            {arvore.tipos.map((tipo) => (
                                <li key={tipo.id} className="catalogo__linha catalogo__linha--coluna">
                                    <details>
                                        <summary>
                                            {tipo.title}
                                            {tipo.status_id === 2 && " (inativo)"}
                                            {!!tipo.visibilidade?.produtos && (
                                                <small> · {tipo.visibilidade.produtos} produtos</small>
                                            )}
                                        </summary>
                                        {doTipo(tipo.id)?.marcas?.length ? (
                                            <ul>
                                                {doTipo(tipo.id).marcas.map((m: any) => (
                                                    <li key={m.id}>
                                                        {m.title} ({m.produtos})
                                                        {m.modelos.length > 0 && <>{" › "}{m.modelos.map((x: any) => `${x.title} (${x.produtos})`).join(", ")}</>}
                                                    </li>
                                                ))}
                                            </ul>
                                        ) : (
                                            <p className="produtos__dica">Nenhuma marca com produto visível neste tipo.</p>
                                        )}
                                    </details>
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section className="catalogo__secao">
                        <div className="catalogo__topo">
                            <h3 className="produtos__subtitulo">Marca › modelo</h3>
                            {editavel && <button type="button" className="button button--secondary" onClick={() => adicionar("moto", "marca")}>+ Marca</button>}
                        </div>
                        <ul className="catalogo__lista">
                            {arvore.marcas.map(({ marca, modelos }) => (
                                <li key={marca.id}>
                                    <ul className="catalogo__lista">
                                        {linha(marca, arvore.marcas.map((m) => m.marca))}
                                        <li>
                                            <ul className="catalogo__lista catalogo__lista--filhos">
                                                {modelos.map((m) => linha(m, modelos))}
                                                <li>
                                                    {editavel && <button type="button" className="catalogo__novo" onClick={() => adicionar("moto", `modelo de ${marca.title}`, marca)}>
                                                        + Modelo de {marca.title}
                                                    </button>}
                                                </li>
                                            </ul>
                                        </li>
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    </section>

                    {arvore.planos.map(({ grupo, titulo, nos: itens }) => (
                        <section key={grupo} className="catalogo__secao">
                            <div className="catalogo__topo">
                                <h3 className="produtos__subtitulo">{titulo}</h3>
                                {editavel && <button type="button" className="button button--secondary" onClick={() => adicionar(grupo, titulo.toLowerCase())}>+ {titulo}</button>}
                            </div>
                            <ul className="catalogo__lista">{itens.map((n) => linha(n, itens))}</ul>
                        </section>
                    ))}
                </div>
            )}
        </Content>
    );
};
