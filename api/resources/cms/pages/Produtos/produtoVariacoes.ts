// Variações do produto (#180): grupos de opção editados no form como
// "nome" + "opções separadas por vírgula". Ver ADR 0019.

export type VariacaoGrupo = { nome: string; valores: string[] };
export type VariacaoCampo = { nome: string; valores: string };

export const MAX_GRUPOS = 3;

export const SUGESTOES_DE_NOME = ["Modelo", "Cor", "Ano"];

/** Linhas do form: os grupos salvos + linhas vazias até completar MAX_GRUPOS. */
export function gruposParaCampos(grupos: unknown): VariacaoCampo[] {
    const campos: VariacaoCampo[] = (Array.isArray(grupos) ? grupos : [])
        .filter((g) => g && typeof g.nome === "string" && Array.isArray(g.valores))
        .slice(0, MAX_GRUPOS)
        .map((g) => ({ nome: g.nome, valores: g.valores.join(", ") }));

    while (campos.length < MAX_GRUPOS) campos.push({ nome: "", valores: "" });

    return campos;
}

/** "KS, ES , ks,," → ["KS", "ES", "ks"]: apara, tira vazios e repetidos exatos. */
export function separarValores(texto: string): string[] {
    const valores: string[] = [];
    for (const parte of texto.split(/[,;\n]/)) {
        const valor = parte.trim();
        if (valor && !valores.includes(valor)) valores.push(valor);
    }
    return valores;
}

/** Payload da API: só os grupos preenchidos (linha vazia é ignorada). */
export function camposParaGrupos(campos: VariacaoCampo[]): VariacaoGrupo[] {
    return campos
        .map((campo) => ({
            nome: campo.nome.trim(),
            valores: separarValores(campo.valores),
        }))
        .filter((grupo) => grupo.nome !== "" || grupo.valores.length > 0);
}

/** Erro legível da primeira linha incompleta, ou null. */
export function erroDasVariacoes(campos: VariacaoCampo[]): string | null {
    for (const grupo of camposParaGrupos(campos)) {
        if (grupo.nome === "")
            return `Dê um nome para a variação com as opções "${grupo.valores.join(", ")}" (ex.: Modelo, Cor).`;
        if (grupo.valores.length === 0)
            return `Informe as opções da variação "${grupo.nome}", separadas por vírgula.`;
    }
    return null;
}

/** Quantas combinações o cliente vai ver na grade (2 modelos × 3 cores = 6). */
export function totalDeCombinacoes(campos: VariacaoCampo[]): number {
    const grupos = camposParaGrupos(campos).filter((g) => g.valores.length > 0);
    return grupos.length === 0
        ? 0
        : grupos.reduce((total, g) => total * g.valores.length, 1);
}
