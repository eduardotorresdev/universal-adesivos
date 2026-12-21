import { Content } from "@cms/components";
import { Breadcrumb, BreadcrumbItem } from "@cms/components/Breadcrumb/Breadcrumb";
import api from "@cms/api";
import { useCallback, useEffect, useState } from "react";
import { toast } from "react-toastify";
import Swal from "sweetalert2";
import { documento, PENDENTES_ATUALIZAR, quando } from "./pendentes";
import "./Clientes.sass";

type Cadastro = {
    id: number;
    loja: string | null;
    nome: string;
    documento: string | null;
    cidade: string | null;
    whatsapp: string | null;
    whatsapp_link: string | null;
    motivo: string | null;
    created_at: string;
};
type Aba = "pendente" | "recusado";

// Paleta do CMS para o SweetAlert, que não lê Sass.
const SWAL_RECUSAR = "#ca0b00";
const SWAL_CANCELAR = "#9da5b1";

/**
 * Clientes › Aguardando aprovação (cadastro com aprovação antes do preço). Aprovar é um clique;
 * recusar pede confirmação, com motivo opcional que vai no e-mail. Recusados ficam na outra aba e
 * podem ser aprovados depois.
 */
export const ClientesAprovacao = () => {
    const [aba, setAba] = useState<Aba>("pendente");
    const [listas, setListas] = useState<Record<Aba, Cadastro[] | null>>({ pendente: null, recusado: null });
    const [ocupado, setOcupado] = useState<number | null>(null);

    const carregar = useCallback(async () => {
        try {
            const [p, r] = await Promise.all(
                (["pendente", "recusado"] as Aba[]).map((a) => api.get("cadastros", { params: { aprovacao: a } }))
            );
            setListas({ pendente: p.data.data, recusado: r.data.data });
        } catch {
            toast.error("Não foi possível carregar os cadastros");
        }
    }, []);

    useEffect(() => {
        carregar();
    }, [carregar]);

    const depois = async () => {
        await carregar();
        window.dispatchEvent(new Event(PENDENTES_ATUALIZAR));
    };

    const aprovar = async (c: Cadastro) => {
        setOcupado(c.id);
        try {
            await api.post(`clientes/${c.id}/aprovacoes`);
            toast.success(`${c.loja ?? c.nome} aprovado: já vê os preços`);
            await depois();
        } catch {
            toast.error("Não foi possível aprovar o cadastro");
        } finally {
            setOcupado(null);
        }
    };

    const recusar = (c: Cadastro) => {
        Swal.fire({
            // titleText, não title: o title do SweetAlert é HTML e loja/nome vêm do cadastro público (XSS).
            titleText: `Recusar o cadastro de ${c.loja ?? c.nome}?`,
            html: "Ele recebe um e-mail dizendo que o cadastro não foi aprovado, com o WhatsApp da Universal para conversar. Continua vendo o catálogo, sem preço.",
            input: "textarea",
            inputLabel: "Motivo (opcional, vai no e-mail)",
            inputPlaceholder: "Ex.: vendemos só para lojas com CNPJ.",
            inputAttributes: { maxlength: "500", "aria-label": "Motivo (opcional, vai no e-mail)" },
            showCancelButton: true,
            confirmButtonText: "Recusar cadastro",
            confirmButtonColor: SWAL_RECUSAR,
            cancelButtonText: "Cancelar",
            cancelButtonColor: SWAL_CANCELAR,
            reverseButtons: true,
            showLoaderOnConfirm: true,
            preConfirm: async (motivo: string) => {
                try {
                    await api.post(`clientes/${c.id}/recusas`, { motivo: motivo?.trim() || null });
                } catch {
                    Swal.showValidationMessage("Não foi possível recusar o cadastro");
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        }).then(async (r) => {
            if (r.isConfirmed) {
                toast.success("Cadastro recusado");
                await depois();
            }
        });
    };

    const lista = listas[aba];
    const total = (a: Aba) => (listas[a] === null ? "" : ` (${listas[a]!.length})`);

    return (
        <Content>
            <Breadcrumb>
                <BreadcrumbItem link="/">Página inicial</BreadcrumbItem>
                <BreadcrumbItem>Clientes</BreadcrumbItem>
                <BreadcrumbItem>Aguardando aprovação</BreadcrumbItem>
            </Breadcrumb>

            <h2 className="title">Cadastros aguardando aprovação</h2>

            <div className="aprovacao__abas" role="tablist">
                {(["pendente", "recusado"] as Aba[]).map((a) => (
                    <button
                        key={a}
                        type="button"
                        role="tab"
                        aria-selected={aba === a}
                        className={`aprovacao__aba ${aba === a ? "aprovacao__aba--ativa" : ""}`}
                        onClick={() => setAba(a)}
                    >
                        {a === "pendente" ? "Aguardando" : "Recusados"}
                        {total(a)}
                    </button>
                ))}
            </div>

            {lista === null ? null : lista.length === 0 ? (
                <p className="aprovacao__vazio">
                    {aba === "pendente" ? "Nenhum cadastro aguardando aprovação." : "Nenhum cadastro recusado."}
                </p>
            ) : (
                <div className="aprovacao__tabela-wrap">
                    <table className="aprovacao__tabela">
                        <thead>
                            <tr>
                                <th>Loja</th>
                                <th>Documento</th>
                                <th>Cidade</th>
                                <th>WhatsApp</th>
                                <th>{aba === "pendente" ? "Cadastrado" : "Motivo"}</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            {lista.map((c) => (
                                <tr key={c.id}>
                                    <td>
                                        <strong>{c.loja ?? c.nome}</strong>
                                        <span className="aprovacao__sub">{c.nome}</span>
                                    </td>
                                    <td>{documento(c.documento)}</td>
                                    <td>{c.cidade}</td>
                                    <td>
                                        {c.whatsapp}
                                        {c.whatsapp_link && (
                                            <>
                                                {" · "}
                                                <a href={c.whatsapp_link} target="_blank" rel="noreferrer" className="aprovacao__wa">
                                                    abrir<span className="sr-only"> conversa com {c.nome} no WhatsApp</span>
                                                </a>
                                            </>
                                        )}
                                    </td>
                                    <td>{aba === "pendente" ? quando(c.created_at) : c.motivo ?? "—"}</td>
                                    <td>
                                        <div className="aprovacao__acoes">
                                            <button
                                                type="button"
                                                className="aprovacao__aprovar"
                                                disabled={ocupado === c.id}
                                                onClick={() => aprovar(c)}
                                            >
                                                ✓ Aprovar
                                            </button>
                                            {aba === "pendente" && (
                                                <button type="button" className="aprovacao__recusar" onClick={() => recusar(c)}>
                                                    Recusar
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <p className="aprovacao__nota">
                Aprovou: o cliente recebe aviso no app e por e-mail e já vê os preços. Os aprovados vão para Clientes › Listagem, com os outros.
            </p>
        </Content>
    );
};
