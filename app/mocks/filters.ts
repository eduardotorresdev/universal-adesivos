/** Pré-filtros e ordenação mockados — portado de `data.js` + `filters.jsx`. */

export const scopes = ['Todos', 'Promoções', 'Lançamentos'];
export const tipos = ['Todos tipos', 'Adesivos', 'Amarração', 'Capas', 'Manetes', 'Rodas'];

// [nome, contagem]
export const tiposProduto: [string, number][] = [
  ['Adesivos protetores', 122],
  ['Adesivos diversos', 86],
  ['Adesivos de roda', 24],
  ['Capas de banco', 34],
  ['Manetes', 22],
  ['Carteira p/ documentos', 8],
  ['Colete infantil', 4],
  ['Produtos variados', 31],
];

export const motos: [string, number][] = [
  ['Biz 125 4pç (até 2017)', 14],
  ['Biz 100/125 2pç', 11],
  ['Biz 125 09/10', 9],
  ['Biz 18/24', 12],
  ['Biz 2025', 6],
  ['CG 160 / CBR 250', 18],
  ['Titan 150', 10],
  ['Bros 150', 8],
  ['Bros 160 / XRE 190', 13],
  ['CB 250 / Twist', 7],
  ['Mod. Gravata', 5],
  ['Pop 110i', 9],
];

export const prodCount: Record<string, number> = {};
tiposProduto.forEach(([n, q]) => (prodCount[n] = q));
motos.forEach(([n, q]) => (prodCount[n] = q));

export const embalagens = ['Unidade', 'Embalagem', 'Cartela', 'Pares'];

// Opções de ordenação exibidas no menu do catálogo (rótulos do design).
// "Relevantes" saiu (#106): era a mesma ordem que "Nome · A–Z".
export const sortOptions = [
  'Menor preço',
  'Maior preço',
  'Lançamentos',
  'Nome · A–Z',
];

// Faixas de preço (presets) do drawer.
export const priceRanges: [number, number][] = [
  [0, 10],
  [10, 30],
  [30, 50],
  [50, 120],
];

export type FilterState = {
  tipos: string[];
  motos: string[];
  embalagem: string[];
  ofertas: string[]; // 'promo' | 'lanc' | 'fav'
  pmin: number;
  pmax: number;
};

export const emptyFilterState: FilterState = {
  tipos: [],
  motos: [],
  embalagem: [],
  ofertas: [],
  pmin: 0,
  pmax: 120,
};

/** Contagem mockada (parte do pré-filtro moto>tipo e estreita c/ os demais). */
export function mockCount(s: FilterState): number {
  let n: number;
  if (s.motos.length) n = s.motos.reduce((a, m) => a + (prodCount[m] || 0), 0);
  else if (s.tipos.length) n = s.tipos.reduce((a, t) => a + (prodCount[t] || 0), 0);
  else n = 596;
  if (s.embalagem.length) n = Math.round(n * (0.5 + 0.15 * s.embalagem.length));
  if (s.ofertas.includes('promo')) n = Math.round(n * 0.42);
  if (s.ofertas.includes('lanc')) n = Math.round(n * 0.5);
  if (s.ofertas.includes('fav')) n = Math.round(n * 0.3);
  n = Math.round(n * (1 - ((120 - s.pmax) / 120) * 0.4 - (s.pmin / 120) * 0.3));
  return Math.max(0, n);
}

export function activeFilterCount(s: FilterState): number {
  return (
    s.tipos.length +
    s.motos.length +
    s.embalagem.length +
    s.ofertas.length +
    (s.pmin > 0 || s.pmax < 120 ? 1 : 0)
  );
}
