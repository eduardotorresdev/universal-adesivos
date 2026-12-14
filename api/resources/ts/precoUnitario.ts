/**
 * Preço por unidade e "leve mais, pague menos" de uma embalagem (#156). Tudo derivado de
 * `price` (total do pacote) / `quantidade`; sem campo no CMS. Cópia da regra do app (`app/lib/precoUnitario.ts`) e do Blade
 * (`App\Support\PrecoUnitario`); mudou uma, mude as três.
 */
// O Eloquent pode mandar o decimal como string ("16.00") e a quantidade também.
export type EmbalagemPreco = { price: number | string; quantidade?: number | string | null; unidade?: 'un' | 'par' | string | null };

export type PrecoUnitario = {
  /** Preço de 1 unidade, em centavos arredondados (BRL). */
  unitario: number;
  quantidade: number;
  /** O que a quantidade conta: `un` ou `par` (tipos "com pares"). Sufixo de "R$ X/par". */
  unidade: 'un' | 'par';
  /** Desconto por unidade contra a embalagem de menor quantidade; `null` se não economiza. */
  economia: { pct: number; porUnidade: number } | null;
};

const centavos = (v: number) => Math.round(v * 100) / 100;

/**
 * Rótulo do botão de adicionar (pedido do dono): com pacote (quantidade > 1), "Adicionar · R$ 229,00", o total
 * já multiplicado pela quantidade. Espaços inquebráveis: se quebrar, é depois do "·", nunca no valor.
 * Mesma regra do app (`app/lib/precoUnitario.ts`).
 */
export function rotuloAdicionar(pkg: EmbalagemPreco | undefined, qtd = 1, base = "Adicionar"): string {
    if (!pkg || Number(pkg.quantidade ?? 1) <= 1) return base;
    const total = (Number(pkg.price) * Math.max(1, qtd)).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return `${base}\u00a0· R$\u00a0${total}`;
}

/**
 * Rótulos curtos das embalagens, os mesmos do app (`rotulosPorQuantidade`): "Pacote 5 un." / "Cartela 10 un." /
 * "1 un." / "1 par" / "Pacote 10 pares". `undefined` se alguma não diz a quantidade ou se dois ficariam iguais.
 */
export function rotulosCurtosEmbalagem(
    pkgs: { quantidade?: number | string | null; unidade?: string | null; label?: string | null }[]
): string[] | undefined {
    if (!pkgs.every((p) => Number(p.quantidade) >= 1)) return undefined;
    const rotulos = pkgs.map((p) => {
        const q = Number(p.quantidade);
        const qtd = `${q} ${p.unidade === "par" ? (q > 1 ? "pares" : "par") : "un."}`;
        return q > 1 ? `${/^cartela/i.test(p.label ?? "") ? "Cartela" : "Pacote"} ${qtd}` : qtd;
    });
    return new Set(rotulos).size === rotulos.length ? rotulos : undefined;
}

/** Textos da tela: "cada" / "cada par", "por unidade" / "por par", "/un" / "/par". */
export const textosDaUnidade = (u: 'un' | 'par') =>
  u === 'par' ? { cada: 'cada par', por: 'por par', barra: '/par' } : { cada: 'cada', por: 'por unidade', barra: '/un' };
const unidadeDe = (p: EmbalagemPreco): 'un' | 'par' => (p.unidade === 'par' ? 'par' : 'un');

/** `null` quando a embalagem tem 1 unidade (ou não diz quantas): nada muda na tela. */
export function precoUnitario(pkgs: EmbalagemPreco[], i: number): PrecoUnitario | null {
  const pk = pkgs[i];
  const qtd = Number(pk?.quantidade) || 0;
  if (!pk || qtd <= 1) return null;
  const unitario = centavos(Number(pk.price) / qtd);
  const unidade = unidadeDe(pk);

  // Referência: a de menor quantidade **da mesma unidade** (par não se compara com unidade).
  const ref = pkgs.reduce<EmbalagemPreco | null>(
    (min, p) => (unidadeDe(p) === unidade && Number(p.quantidade) >= 1 && (!min || Number(p.quantidade) < Number(min.quantidade)) ? p : min),
    null,
  );
  let economia: PrecoUnitario['economia'] = null;
  if (ref && ref !== pk && Number(ref.quantidade) < qtd) {
    const refUnitario = centavos(Number(ref.price) / Number(ref.quantidade));
    const porUnidade = centavos(refUnitario - unitario);
    // Para baixo: "-12%" nunca promete mais do que o cliente economiza. Pacote mais caro por unidade: sem selo.
    const pct = Math.floor((porUnidade / refUnitario) * 100);
    if (porUnidade > 0 && pct >= 1) economia = { pct, porUnidade };
  }
  return { unitario, quantidade: qtd, unidade, economia };
}

/**
 * Embalagem pré-selecionada (#156): a de menor preço por unidade entre as que economizam contra a de
 * menor quantidade (empate: a de menor quantidade). Nenhuma economiza → a primeira, como antes.
 */
export function embalagemPadrao(pkgs: EmbalagemPreco[]): number {
  // Só compara com a unidade da 1ª embalagem: preço de 1 par e de 1 unidade não se comparam.
  const unidadeBase = pkgs[0] ? unidadeDe(pkgs[0]) : 'un';
  let melhor = 0;
  let melhorUn: PrecoUnitario | null = null;
  pkgs.forEach((_, i) => {
    const un = precoUnitario(pkgs, i);
    if (!un?.economia || un.unidade !== unidadeBase) return;
    if (!melhorUn || un.unitario < melhorUn.unitario || (un.unitario === melhorUn.unitario && un.quantidade < melhorUn.quantidade)) {
      melhor = i;
      melhorUn = un;
    }
  });
  return melhor;
}
