/**
 * Preço por unidade e "leve mais, pague menos" de uma embalagem (#156). Tudo derivado de
 * `price` (total do pacote) / `quantidade`; sem campo no CMS. Mesma regra do site/CMS
 * (`api/resources/ts/precoUnitario.ts`) e do Blade (`App\Support\PrecoUnitario`); mudou uma, mude as três.
 */
import { PixelRatio } from 'react-native';
import { brl } from './brl';
import { BUTTON_GAP, BUTTON_ICON, BUTTON_PADDING_X } from '@/components/ui/Button';

export type EmbalagemPreco = { price: number; quantidade?: number; unidade?: 'un' | 'par' | string | null };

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
 * Rótulo do botão de adicionar (pedido do dono): com pacote (quantidade > 1), "Adicionar · R$ 229,00", com o total
 * já multiplicado pela quantidade escolhida. Se não cabe em `larguraTexto` (pt), vai em 2 linhas sem o "·":
 * "Adicionar" em cima e "R$ 229,00" embaixo (PO). Unidade ou sem embalagem: só "Adicionar".
 */
export function rotuloAdicionar(
  pkg: { price: number; quantidade?: number } | undefined,
  qtd = 1,
  base = 'Adicionar',
  larguraTexto?: number,
) {
  if (!pkg || (pkg.quantidade ?? 1) <= 1) return base;
  const valor = `R$\u00a0${brl(pkg.price * Math.max(1, qtd))}`;
  const emLinha = `${base}\u00a0· ${valor}`;
  // shortcut: largura estimada por caractere (texto base semibold); medir o texto se errar.
  const cabe = larguraTexto === undefined || emLinha.length * 8.6 * PixelRatio.getFontScale() <= larguraTexto;
  return cabe ? emLinha : `${base}\n${valor}`;
}

/** Largura do texto num `Button` com ícone: tira o padding dos dois lados, o ícone e o vão. */
export const larguraTextoDoBotao = (larguraBotao: number) =>
  larguraBotao - 2 * BUTTON_PADDING_X - BUTTON_ICON - BUTTON_GAP;

/** Textos da tela: "cada" / "cada par", "por unidade" / "por par", "/un" / "/par". */
export const textosDaUnidade = (u: 'un' | 'par') =>
  u === 'par' ? { cada: 'cada par', por: 'por par', barra: '/par' } : { cada: 'cada', por: 'por unidade', barra: '/un' };
const unidadeDe = (p: EmbalagemPreco): 'un' | 'par' => (p.unidade === 'par' ? 'par' : 'un');

/** `null` quando a embalagem tem 1 unidade (ou não diz quantas): nada muda na tela. */
export function precoUnitario(pkgs: EmbalagemPreco[], i: number): PrecoUnitario | null {
  const pk = pkgs[i];
  if (!pk?.quantidade || pk.quantidade <= 1) return null;
  const unitario = centavos(pk.price / pk.quantidade);
  const unidade = unidadeDe(pk);

  // Referência: a de menor quantidade **da mesma unidade** (par não se compara com unidade).
  const ref = pkgs.reduce<EmbalagemPreco | null>(
    (min, p) => (unidadeDe(p) === unidade && p.quantidade && p.quantidade >= 1 && (!min || p.quantidade < min.quantidade!) ? p : min),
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
  return { unitario, quantidade: pk.quantidade, unidade, economia };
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
