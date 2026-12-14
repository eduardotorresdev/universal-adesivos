/**
 * Preço em massa da listagem de produtos (#166): tipos da prévia (calculada no servidor), textos
 * e as opções das confirmações (SweetAlert). Versão simplificada pelo dono: um preço novo, absoluto,
 * por embalagem, e o preço antigo (riscado) opcional, "De R$ X por R$ Y".
 */
import Swal, { SweetAlertOptions } from "sweetalert2";

export type Grupo = { chave: string; label: string; produtos: number; com_riscado: number };

export type ItemPrevia = {
    produto_id: number;
    title: string;
    embalagem: string;
    antes: number;
    depois: number;
    riscado_antes: number | null;
    riscado_depois: number | null;
};

export type Previa = {
    selecionados: number;
    grupos: Grupo[];
    alterar?: number;
    fora?: { sem_embalagem: number; sem_mudanca: number };
    itens?: ItemPrevia[];
    paginacao?: { pagina: number; ultima_pagina: number; por_pagina: number; total: number };
};

/** Acima disto (todos do filtro, ou mais de 20), a confirmação pede para digitar o número. */
export const LIMITE_CONFIRMACAO_SIMPLES = 20;

export const MAXIMO = 999999.99; // double(8,2) de quantidade_produtos

export const brl = (v: number) => `R$ ${v.toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const produtos = (n: number) => (n === 1 ? "1 produto" : `${n} produtos`);

/** "12,50", "1.234,5" ou "9.99" → número; vazio ou inválido → null. */
export function lerValor(texto: string): number | null {
    const limpo = texto.trim().replace(/\s|R\$/g, "");
    if (!/^\d{1,3}(\.\d{3})*(,\d+)?$|^\d+([.,]\d+)?$/.test(limpo)) return null;
    const n = Number(limpo.includes(",") ? limpo.replace(/\./g, "").replace(",", ".") : limpo);
    return Number.isFinite(n) ? Math.round(n * 100) / 100 : null;
}

/** Erro do formulário, ou null se dá para pedir a prévia. `antigo` só conta no promocional. */
export function erroDoPreco(preco: number | null, antigo: number | null, promocional: boolean): string | null {
    if (preco === null || preco <= 0) return "Informe o preço novo, maior que zero.";
    if (preco > MAXIMO) return `O preço vai até ${brl(MAXIMO)}.`;
    if (!promocional) return null;
    if (antigo === null || antigo <= 0) return "Informe o preço antigo.";
    if (antigo <= preco) return "O preço antigo tem de ser maior que o novo.";
    if (antigo > MAXIMO) return `O preço vai até ${brl(MAXIMO)}.`;
    return null;
}

/** "36 produtos serão alterados" / "1 produto será alterado" / "Nenhum produto será alterado". */
export const contagem = (n: number) =>
    n === 0 ? "Nenhum produto será alterado" : n === 1 ? "1 produto será alterado" : `${n} produtos serão alterados`;

/** '2 ficam de fora (sem a opção "Unidade")'; vazio se ninguém fica de fora. */
export function foraDaAlteracao(fora: NonNullable<Previa["fora"]>, embalagem: string): string {
    const total = fora.sem_embalagem + fora.sem_mudanca;
    if (total === 0) return "";
    const motivos = [
        fora.sem_embalagem && { q: fora.sem_embalagem, texto: `sem a opção "${embalagem}"` },
        fora.sem_mudanca && {
            q: fora.sem_mudanca,
            texto: fora.sem_mudanca === 1 ? "já está nesse preço" : "já estão nesse preço",
        },
    ].filter(Boolean) as { q: number; texto: string }[];
    const porque = motivos.length === 1 ? motivos[0].texto : motivos.map((m) => `${m.q} ${m.texto}`).join(", ");
    return `${total} ${total === 1 ? "fica" : "ficam"} de fora (${porque})`;
}

/** Aviso do riscado que some quando a alteração não é promocional. */
export const perdemRiscado = (n: number) =>
    n === 1 ? "1 produto perde o preço riscado atual" : `${n} produtos perdem o preço riscado atual`;

export const precisaDigitar = (n: number, todosDoFiltro: boolean) => todosDoFiltro || n > LIMITE_CONFIRMACAO_SIMPLES;

const BOTOES = {
    showCancelButton: true,
    focusCancel: true,
    reverseButtons: true,
    buttonsStyling: false,
    customClass: {
        actions: "confirmacao-massa__acoes confirmacao-massa__acoes--direita",
        confirmButton: "button button--primary",
        cancelButton: "button button--secondary",
    },
    cancelButtonText: "Cancelar",
    showLoaderOnConfirm: true,
} as const;

/** Título da confirmação: "O preço vai mudar para R$ 15,90", mais "(de R$ 29,90)" no promocional. */
export const tituloDaConfirmacao = (preco: number, antigo: number | null) => {
    const valor = (v: number) => brl(v).replace(" ", "\u00a0"); // "R$" não fica sozinho no fim da linha
    return `O preço vai mudar para ${valor(preco)}${antigo !== null ? ` (de ${valor(antigo)})` : ""}`;
};

/**
 * 'Vai modificar o preço de 12 produtos, na opção "Embalagem com 5 unidades".' "Todos os produtos da loja"
 * só quando é verdade: sem filtro E todos os selecionados mudam (N exclui quem não tem a embalagem).
 */
export function textoDaConfirmacao(n: number, embalagem: string, lojaInteira: boolean): string {
    const quem = lojaInteira ? "todos os produtos da loja" : produtos(n);
    return `Vai modificar o preço de ${quem}, na opção "${embalagem}".`;
}

/** Até 20 produtos selecionados à mão: a confirmação simples do #97. */
export function confirmacaoSimples(titulo: string, texto: string): SweetAlertOptions {
    return {
        ...BOTOES,
        title: titulo,
        text: texto,
        icon: "warning",
        confirmButtonText: "Sim, alterar",
    };
}

/**
 * Todos do filtro ou mais de 20: mostra os filtros ativos e só libera o botão com N digitado
 * (a instrução vai no placeholder). O foco começa em Cancelar (o campo vem depois, no Tab).
 * `filtros`: os do "todos do filtro"; vazio na seleção à mão ou sem filtro.
 */
export function confirmacaoDigitada(n: number, titulo: string, texto: string, filtros: string[]): SweetAlertOptions {
    // Elemento, não string: a busca digitada entra como texto, nunca como HTML.
    const corpo = document.createElement("div");
    const frase = document.createElement("p");
    frase.className = "preco-massa__operacao";
    frase.textContent = texto;
    corpo.appendChild(frase);
    if (filtros.length) {
        const lista = document.createElement("ul");
        lista.className = "preco-massa__filtros";
        for (const f of filtros) {
            const item = document.createElement("li");
            item.textContent = f;
            lista.appendChild(item);
        }
        corpo.appendChild(lista);
    }

    return {
        ...BOTOES,
        title: titulo,
        html: corpo,
        icon: "warning",
        input: "text",
        inputPlaceholder: `digite ${n}`,
        inputAttributes: { inputmode: "numeric", autocomplete: "off", "aria-label": `Digite ${n} para confirmar` },
        confirmButtonText: "Alterar preços",
        didOpen: () => {
            const botao = Swal.getConfirmButton()!;
            const campo = Swal.getInput()!;
            botao.disabled = true;
            campo.addEventListener("input", () => {
                botao.disabled = campo.value.trim() !== String(n);
            });
            Swal.getCancelButton()?.focus();
        },
    };
}

/** Filtros ativos da listagem, em texto, para a confirmação. Vazio = sem filtro (a loja toda). */
export function descreverFiltros(
    filtros: Record<string, unknown>,
    nomes: { categorias: { id: number; rotulo: string }[]; segmentos: { id: number; nome: string }[] }
): string[] {
    const linhas: string[] = [];
    if (filtros.search) linhas.push(`Busca: "${filtros.search}"`);
    if (filtros.categoria_no != null) {
        const c = nomes.categorias.find((c) => String(c.id) === String(filtros.categoria_no));
        linhas.push(`Categoria: ${c?.rotulo ?? filtros.categoria_no}`);
    }
    if (filtros.ativo != null) linhas.push(String(filtros.ativo) === "true" ? "Só os ativos" : "Só os inativos");
    if (filtros.exclusivo != null) linhas.push(String(filtros.exclusivo) === "true" ? "Só os exclusivos" : "Só os abertos");
    if (filtros.segmento != null) {
        const g = nomes.segmentos.find((g) => String(g.id) === String(filtros.segmento));
        linhas.push(`Grupo: ${g?.nome ?? filtros.segmento}`);
    }
    return linhas;
}
