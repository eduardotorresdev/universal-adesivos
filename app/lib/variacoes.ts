/**
 * Variações de produto (#180, ADR 0019): grupos de opção do produto (Modelo, Cor…)
 * e o detalhamento da quantidade de uma linha por combinação. A linha do carrinho
 * continua única por produto; `qty` é a soma do detalhamento.
 */
export type VariacaoGrupo = { nome: string; valores: string[] };
export type VariacaoLinha = {
  opcoes: string[];
  quantidade: number;
  /** Snapshot da variante no pedido (ADR 0022, aditivo): só leitura, nunca vai no payload. */
  variante?: { versao?: string | null; cor?: { nome: string; hex?: string | null } | null } | null;
};

/** Variante do produto (ADR 0022): versão + cor, ambas opcionais. */
export type Variante = { versao: string | null; cor: { nome: string; hex: string | null } | null };

/** Rótulo = chave que casa carrinho/pedido com a variante (igual ao `Variacoes::rotulo` da API). */
export const rotuloDe = (v: Pick<Variante, 'versao' | 'cor'>): string =>
  [v.versao, v.cor?.nome].filter((x): x is string => !!x).join(' / ');

const HEX = /^#[0-9a-f]{6}$/i;

/** Variantes válidas do payload (`null`/ausente/lixo → `[]`: API sem a migração volta ao comportamento atual). */
export function limparVariantes(variantes: unknown): Variante[] {
  if (!Array.isArray(variantes)) return [];
  const out: Variante[] = [];
  for (const v of variantes) {
    if (!v || typeof v !== 'object') continue;
    const versao = typeof v.versao === 'string' && v.versao.trim() ? v.versao.trim() : null;
    const nome = typeof v.cor?.nome === 'string' && v.cor.nome.trim() ? v.cor.nome.trim() : null;
    if (!versao && !nome) continue;
    const hex = nome && typeof v.cor.hex === 'string' && HEX.test(v.cor.hex) ? v.cor.hex : null;
    out.push({ versao, cor: nome ? { nome, hex } : null });
  }
  return out;
}

/**
 * Grupo único "Opção" (mesma forma que a API dá ao app antigo) quando a API só mandou variantes. Com uma variante
 * só não há o que escolher: sem grade (a tela mostra a cor como informação e o pedido leva a variante, no servidor).
 */
export function gruposDeVariantes(variantes: Variante[]): VariacaoGrupo[] {
  return variantes.length > 1 ? [{ nome: 'Opção', valores: variantes.map(rotuloDe) }] : [];
}

/** Cor da linha (grade/carrinho/pedido): snapshot do pedido, senão a variante do produto pelo rótulo. */
export function corDaLinha(linha: VariacaoLinha, variantes?: Variante[]): { nome: string; hex: string | null } | null {
  const snap = linha.variante?.cor;
  if (snap?.nome) return { nome: snap.nome, hex: snap.hex && HEX.test(snap.hex) ? snap.hex : null };
  if (linha.opcoes.length !== 1) return null;
  return variantes?.find((v) => rotuloDe(v) === linha.opcoes[0])?.cor ?? null;
}

/** Hexes (únicos, só os válidos) das cores escolhidas num detalhamento. */
export function hexesDe(linhas: VariacaoLinha[] | null | undefined, variantes?: Variante[]): string[] {
  const hexes = (linhas ?? []).map((l) => corDaLinha(l, variantes)?.hex).filter((h): h is string => !!h);
  return [...new Set(hexes)];
}

/** Payload de carrinho/pedido: contrato legado, só `{opcoes, quantidade}` (o servidor deriva o snapshot da variante). */
export const paraPayload = (linhas: VariacaoLinha[]): { opcoes: string[]; quantidade: number }[] =>
  linhas.map(({ opcoes, quantidade }) => ({ opcoes, quantidade }));

/** Grupos válidos do payload da API (`null`/lixo → `[]`). */
export function limparGrupos(grupos: unknown): VariacaoGrupo[] {
  if (!Array.isArray(grupos)) return [];
  return grupos.filter(
    (g): g is VariacaoGrupo =>
      !!g && typeof g.nome === 'string' && Array.isArray(g.valores) && g.valores.length > 0,
  );
}

export function temVariacoes(product: { variacoes?: VariacaoGrupo[] } | undefined): boolean {
  return (product?.variacoes?.length ?? 0) > 0;
}

/** Chave estável de uma combinação (p/ mapas de quantidade). */
export const chaveDe = (opcoes: string[]) => JSON.stringify(opcoes);

/** Todas as combinações, na ordem dos grupos: [[KS, Azul], [KS, Preto], [ES, Azul]…]. */
export function combinacoes(grupos: VariacaoGrupo[]): string[][] {
  return grupos.reduce<string[][]>(
    (acc, g) => acc.flatMap((prefixo) => g.valores.map((v) => [...prefixo, v])),
    grupos.length ? [[]] : [],
  );
}

export function totalDe(variacoes: VariacaoLinha[] | null | undefined): number {
  return (variacoes ?? []).reduce((soma, v) => soma + v.quantidade, 0);
}

/** Mapa chave→quantidade → detalhamento, na ordem da grade e sem zeros. */
export function detalhar(grupos: VariacaoGrupo[], quantidades: Record<string, number>): VariacaoLinha[] {
  return combinacoes(grupos)
    .map((opcoes) => ({ opcoes, quantidade: quantidades[chaveDe(opcoes)] ?? 0 }))
    .filter((v) => v.quantidade > 0);
}

export function quantidadesDe(variacoes: VariacaoLinha[] | null | undefined): Record<string, number> {
  const mapa: Record<string, number> = {};
  for (const v of variacoes ?? []) mapa[chaveDe(v.opcoes)] = v.quantidade;
  return mapa;
}

/** "2× KS / Azul · 1× ES / Preto" — leitura no carrinho e na revisão. */
export function resumoDe(variacoes: VariacaoLinha[] | null | undefined): string | null {
  if (!variacoes?.length) return null;
  return variacoes.map((v) => `${v.quantidade}× ${v.opcoes.join(' / ')}`).join(' · ');
}
