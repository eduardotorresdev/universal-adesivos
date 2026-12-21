import { useEffect, useState } from "react";
import api from "@cms/api";

/** Evento que a tela de aprovação dispara depois de aprovar/recusar: menu e Página Inicial recontam. */
export const PENDENTES_ATUALIZAR = "cadastros:atualizar";

/** Cadastros aguardando aprovação (contador do menu Clientes e card da Página Inicial). */
export function usePendentes(ativo = true) {
    const [pendentes, setPendentes] = useState(0);

    useEffect(() => {
        if (!ativo) return;
        const contar = () =>
            api
                .get("cadastros", { params: { aprovacao: "pendente" } })
                .then((r) => setPendentes(r.data.meta?.pendentes ?? 0))
                .catch(() => {});
        contar();
        window.addEventListener(PENDENTES_ATUALIZAR, contar);
        return () => window.removeEventListener(PENDENTES_ATUALIZAR, contar);
    }, [ativo]);

    return pendentes;
}

/** "hoje, 09:12" / "ontem, 17:40" / "12/12, 08:03". */
export function quando(iso: string, agora = new Date()): string {
    const d = new Date(iso);
    const hora = d.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });
    const dia = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
    const dias = Math.round((dia(agora) - dia(d)) / 86400000);
    if (dias === 0) return `hoje, ${hora}`;
    if (dias === 1) return `ontem, ${hora}`;
    return `${d.toLocaleDateString("pt-BR", { day: "2-digit", month: "2-digit" })}, ${hora}`;
}

/** "CNPJ 11.222.333/0001-81" / "CPF 529.982.247-25" (o servidor já manda formatado). */
export function documento(doc: string | null): string {
    if (!doc) return "";
    return `${doc.replace(/\D/g, "").length === 14 ? "CNPJ" : "CPF"} ${doc}`;
}
