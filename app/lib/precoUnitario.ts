/**
 * Preço por unidade e "leve mais, pague menos" de uma embalagem (#156). Tudo derivado de
 * `price` (total do pacote) / `quantidade`; sem campo no CMS. Mesma regra do site/CMS
 * (`api/resources/ts/precoUnitario.ts`) e do Blade (`App\Support\PrecoUnitario`); mudou uma, mude as três.
 */
export type EmbalagemPreco = { price: number; quantidade?: number };

export type PrecoUnitario = {
  /** Preço de 1 unidade, em centavos arredondados (BRL). */
  unitario: number;
  quantidade: number;
  /** Desconto por unidade contra a embalagem de menor quantidade; `null` se não economiza. */
  economia: { pct: number; porUnidade: number } | null;
};

const centavos = (v: number) => Math.round(v * 100) / 100;

/** `null` quando a embalagem tem 1 unidade (ou não diz quantas): nada muda na tela. */
export function precoUnitario(pkgs: EmbalagemPreco[], i: number): PrecoUnitario | null {
  const pk = pkgs[i];
  if (!pk?.quantidade || pk.quantidade <= 1) return null;
  const unitario = centavos(pk.price / pk.quantidade);

  // Referência: a embalagem de menor quantidade (normalmente a "1 unidade").
  const ref = pkgs.reduce<EmbalagemPreco | null>(
    (min, p) => (p.quantidade && p.quantidade >= 1 && (!min || p.quantidade < min.quantidade!) ? p : min),
    null,
  );
  let economia: PrecoUnitario['economia'] = null;
  if (ref && ref !== pk && ref.quantidade! < pk.quantidade) {
    const refUnitario = centavos(ref.price / ref.quantidade!);
    const porUnidade = centavos(refUnitario - unitario);
    // Para baixo: "-12%" nunca promete mais do que o cliente economiza. Pacote mais caro por unidade: sem selo.
    const pct = Math.floor((porUnidade / refUnitario) * 100);
    if (porUnidade > 0 && pct >= 1) economia = { pct, porUnidade };
  }
  return { unitario, quantidade: pk.quantidade, economia };
}

/**
 * Embalagem pré-selecionada (#156): a de menor preço por unidade entre as que economizam contra a de
 * menor quantidade (empate: a de menor quantidade). Nenhuma economiza → a primeira, como antes.
 */
export function embalagemPadrao(pkgs: EmbalagemPreco[]): number {
  let melhor = 0;
  let melhorUn: PrecoUnitario | null = null;
  pkgs.forEach((_, i) => {
    const un = precoUnitario(pkgs, i);
    if (!un?.economia) return;
    if (!melhorUn || un.unitario < melhorUn.unitario || (un.unitario === melhorUn.unitario && un.quantidade < melhorUn.quantidade)) {
      melhor = i;
      melhorUn = un;
    }
  });
  return melhor;
}
