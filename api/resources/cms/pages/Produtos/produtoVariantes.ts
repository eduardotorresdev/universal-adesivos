// Variantes do produto (ADR 0022, fase 2): cada linha amarra versão + cor (nome e hex).
// Até 5 cores distintas, todas opcionais; o preço é o mesmo para todas.

export type VarianteCampo = { versao: string; cor: string; hex: string };
export type VariantePayload = {
    versao: string | null;
    cor: { nome: string; hex: string } | null;
};

export const MAX_CORES = 5;
export const MAX_VARIANTES = 30;
/** Só para mostrar no seletor: a variante nova começa sem tom e o salvamento exige escolher um. */
export const HEX_PADRAO = "#cccccc";

export const novaVariante = (): VarianteCampo => ({
    versao: "",
    cor: "",
    hex: "",
});

/** Linhas do form a partir do produto salvo. */
export function variantesParaCampos(variantes: unknown): VarianteCampo[] {
    return (Array.isArray(variantes) ? variantes : []).map((v) => ({
        versao: v?.versao ?? "",
        cor: v?.cor?.nome ?? "",
        hex: v?.cor?.hex ?? "",
    }));
}

/** Payload da API: linha sem versão nem cor é ignorada. */
export function camposParaVariantes(campos: VarianteCampo[]): VariantePayload[] {
    return campos
        .map((c) => ({
            versao: c.versao.trim() || null,
            cor: c.cor.trim() ? { nome: c.cor.trim(), hex: c.hex } : null,
        }))
        .filter((v) => v.versao || v.cor);
}

/** Cores distintas (por nome, sem diferenciar caixa). */
export function totalDeCores(campos: VarianteCampo[]): number {
    return new Set(
        camposParaVariantes(campos)
            .filter((v) => v.cor)
            .map((v) => v.cor!.nome.toLowerCase())
    ).size;
}

/** Erro legível, ou null. */
export function erroDasVariantes(campos: VarianteCampo[]): string | null {
    if (camposParaVariantes(campos).length > MAX_VARIANTES)
        return `Use no máximo ${MAX_VARIANTES} variantes.`;
    const semTom = campos.find((c) => c.cor.trim() && !c.hex);
    if (semTom) return `Escolha o tom da cor "${semTom.cor.trim()}".`;
    if (totalDeCores(campos) > MAX_CORES)
        return `Um produto pode ter no máximo ${MAX_CORES} cores.`;
    return null;
}

// --- Montar as combinações sem digitar linha por linha. ---

export type Cor = { nome: string; hex: string };

/** Cores que a loja mais usa: um toque escolhe nome e tom de uma vez. */
export const CORES_COMUNS: Cor[] = [
    { nome: "Preta", hex: "#111111" },
    { nome: "Branca", hex: "#ffffff" },
    { nome: "Vermelha", hex: "#d92828" },
    { nome: "Azul", hex: "#2367d1" },
    { nome: "Amarela", hex: "#f2c618" },
    { nome: "Verde", hex: "#2e9e4f" },
    { nome: "Laranja", hex: "#ff870f" },
    { nome: "Prata", hex: "#b8bcc2" },
    { nome: "Dourada", hex: "#c9a227" },
    { nome: "Rosa", hex: "#e85a9b" },
    { nome: "Cinza", hex: "#7a7a7a" },
    { nome: "Roxa", hex: "#7b3fb5" },
];

/** "Preto", "preta " e "PRETA" são a mesma cor para achar o tom. */
const chaveDaCor = (nome: string) =>
    nome
        .trim()
        .toLowerCase()
        .normalize("NFD")
        .replace(/[̀-ͯ]/g, "")
        .replace(/[ao]$/, "");

/** Tom de uma cor pelo nome: primeiro o que o produto já usa, depois a lista de cores comuns. */
export function tomDaCor(nome: string, campos: VarianteCampo[] = []): string | null {
    const chave = chaveDaCor(nome);
    if (!chave) return null;
    const usada = campos.find((c) => c.hex && chaveDaCor(c.cor) === chave);
    return (
        usada?.hex ??
        CORES_COMUNS.find((c) => chaveDaCor(c.nome) === chave)?.hex ??
        null
    );
}

/**
 * Troca o nome da cor de uma linha. O tom acompanha enquanto ninguém o escolheu à mão
 * (vazio ou igual ao tom automático do nome anterior).
 */
export function trocarCor(
    linha: VarianteCampo,
    nome: string,
    outras: VarianteCampo[] = []
): VarianteCampo {
    const automatico = !linha.hex || linha.hex === tomDaCor(linha.cor, outras);
    return {
        ...linha,
        cor: nome,
        hex: automatico ? tomDaCor(nome, outras) ?? "" : linha.hex,
    };
}

/** "KSS / Vermelha": o mesmo rótulo que o cliente vê (Variacoes::rotulo na API). */
export const rotuloDaVariante = (c: VarianteCampo): string =>
    [c.versao.trim(), c.cor.trim()].filter(Boolean).join(" / ");

/**
 * Junta às linhas atuais todas as combinações de versões × cores ("KS, ES" × Vermelha, Preta = 4).
 * Só versões ou só cores também vale. Não repete o que já existe e descarta linha em branco.
 */
export function montarCombinacoes(
    versoesTexto: string,
    cores: Cor[],
    atuais: VarianteCampo[] = []
): VarianteCampo[] {
    const versoes = versoesTexto
        .split(/[,;\n]/)
        .map((v) => v.trim())
        .filter(Boolean);
    const linhas = atuais.filter((c) => rotuloDaVariante(c));
    const existentes = new Set(linhas.map((c) => rotuloDaVariante(c).toLowerCase()));

    for (const versao of versoes.length ? versoes : [""]) {
        for (const cor of cores.length ? cores : [{ nome: "", hex: "" }]) {
            const nova = { versao, cor: cor.nome, hex: cor.hex };
            const rotulo = rotuloDaVariante(nova).toLowerCase();
            if (!rotulo || existentes.has(rotulo)) continue;
            existentes.add(rotulo);
            linhas.push(nova);
        }
    }
    return linhas;
}

/** "Código já usado no produto X" (o código não é único: só avisa). */
export function avisoDeCodigo(
    produtos: { id: number; title: string }[]
): string | null {
    if (produtos.length === 0) return null;
    const nomes = produtos.map((p) => `${p.title} (#${p.id})`).join(", ");
    return `Código já usado no produto ${nomes}. Pode salvar mesmo assim.`;
}
