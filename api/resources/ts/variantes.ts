export interface Variante {
    versao: string | null;
    cor: { nome: string; hex: string | null } | null;
}

/** "KSS / Vermelho": mesma regra do servidor (`Variacoes::rotulo`). */
export const rotuloDaVariante = (v: Variante): string =>
    [v.versao, v.cor?.nome].filter((p) => p && String(p).trim() !== "").join(" / ");

/** Variante cujo rótulo é a opção da linha (carrinho/pedido), ou undefined. */
export const varianteDaOpcao = (variantes: Variante[] | null | undefined, opcoes: string[]): Variante | undefined =>
    opcoes.length === 1 ? (variantes ?? []).find((v) => rotuloDaVariante(v) === opcoes[0]) : undefined;
