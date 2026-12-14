/**
 * Preço em massa da listagem de produtos (#166): tipos da prévia (calculada no servidor), textos
 * e as opções das confirmações (SweetAlert).
 */
import Swal, { SweetAlertOptions } from "sweetalert2";

export type Modo = "definir" | "percentual" | "valor";

export type Grupo = { chave: string; label: string; produtos: number };

export type Previa = {
    selecionados: number;
    grupos: Grupo[];
    alterar?: number;
    fora?: Record<"sem_embalagem" | "nao_positivo" | "acima_do_maximo" | "sem_mudanca", number>;
    exemplos?: {
        produto_id: number;
        title: string;
        embalagem: string;
        antes: number;
        depois: number;
        riscado_antes: number | null;
        riscado_depois: number | null;
    }[];
};

export const TODAS = "todas";

/** Acima disto (todos do filtro, ou mais de 20), a confirmação pede para digitar o número. */
export const LIMITE_CONFIRMACAO_SIMPLES = 20;

export type MotivoFora = keyof NonNullable<Previa["fora"]>;

const MOTIVOS_FORA: Record<MotivoFora, [singular: string, plural: string]> = {
    sem_embalagem: ["sem essa embalagem", "sem essa embalagem"],
    nao_positivo: ["ficaria com preço ≤ R$ 0", "ficariam com preço ≤ R$ 0"],
    acima_do_maximo: ["passaria de R$ 999.999,99", "passariam de R$ 999.999,99"],
    sem_mudanca: ["já está nesse preço", "já estão nesse preço"],
};

/** "1 ficaria com preço ≤ R$ 0" / "14 ficariam com preço ≤ R$ 0". */
export const motivoFora = (motivo: MotivoFora, q: number) => `${q} ${MOTIVOS_FORA[motivo][q === 1 ? 0 : 1]}`;

export const brl = (v: number) => `R$ ${v.toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** "12,50", "-10" ou "1.234,5" → número; vazio ou inválido → null. */
export function lerValor(texto: string): number | null {
    const limpo = texto.trim().replace(/\s|R\$/g, "");
    if (!/^[-+]?\d{1,3}(\.\d{3})*(,\d+)?$|^[-+]?\d+([.,]\d+)?$/.test(limpo)) return null;
    const n = Number(limpo.includes(",") ? limpo.replace(/\./g, "").replace(",", ".") : limpo);
    return Number.isFinite(n) ? n : null;
}

export const precisaDigitar = (n: number, todosDoFiltro: boolean) => todosDoFiltro || n > LIMITE_CONFIRMACAO_SIMPLES;

const BOTOES = {
    showCancelButton: true,
    focusCancel: true,
    reverseButtons: true,
    buttonsStyling: false,
    customClass: {
        actions: "confirmacao-massa__acoes",
        confirmButton: "button button--primary",
        cancelButton: "button button--default",
    },
    cancelButtonText: "Cancelar",
    showLoaderOnConfirm: true,
} as const;

const alvo = (n: number) => (n === 1 ? "1 produto" : `${n} produtos`);

/** Até 20 produtos selecionados à mão: a confirmação simples do #97. */
export function confirmacaoSimples(n: number, operacao: string): SweetAlertOptions {
    return {
        ...BOTOES,
        title: `Alterar o preço de ${alvo(n)}?`,
        text: `${operacao}. O preço novo vale na hora, no site e no app.`,
        icon: "warning",
        confirmButtonText: "Sim, alterar",
    };
}

/**
 * Todos do filtro ou mais de 20: mostra os filtros ativos e só libera o botão com N digitado.
 * O foco começa em Cancelar (o campo vem depois, no Tab).
 */
export function confirmacaoDigitada(n: number, filtros: string[], operacao: string): SweetAlertOptions {
    // Elemento, não string: a busca digitada entra como texto, nunca como HTML.
    const corpo = document.createElement("div");
    const oQue = document.createElement("p");
    oQue.className = "preco-massa__operacao";
    oQue.textContent = operacao;
    const lista = document.createElement("ul");
    lista.className = "preco-massa__filtros";
    for (const f of filtros) {
        const item = document.createElement("li");
        item.textContent = f;
        lista.appendChild(item);
    }
    const pedido = document.createElement("p");
    pedido.textContent = `Para confirmar, digite ${n}.`;
    corpo.append(oQue, lista, pedido);

    return {
        ...BOTOES,
        title: `Isso vai alterar ${alvo(n)}`,
        html: corpo,
        icon: "warning",
        input: "text",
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

/** A operação em texto, repetida na confirmação: "−10% em todas as embalagens", "R$ 12,50 em Unidade". */
export function descreverOperacao(modo: Modo, valor: number, embalagem: string | null, riscado: boolean): string {
    const sinal = valor < 0 ? "−" : "+";
    const quanto =
        modo === "definir"
            ? `Preço ${brl(valor)}`
            : modo === "percentual"
              ? `${sinal}${Math.abs(valor).toLocaleString("pt-BR")}%`
              : `${sinal}${brl(Math.abs(valor))}`;
    const onde = embalagem === null ? "todas as embalagens" : embalagem;
    return `${quanto} em ${onde}${riscado ? ", com o preço atual riscado" : ""}`;
}

/** Filtros ativos da listagem, em texto, para a confirmação. */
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
    return linhas.length ? linhas : ["Sem filtro: todos os produtos da loja"];
}
