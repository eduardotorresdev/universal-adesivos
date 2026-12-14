/**
 * Produtos mockados — portado de `data.js` do handoff.
 * Separado de `services/` de propósito: as issues de dados futuras trocam
 * este módulo por chamadas reais à API mantendo a mesma forma para a UI.
 */
import { ImageSourcePropType } from 'react-native';

export type Pkg = {
  /** `quantidade_produto_id` da API (a Embalagem). Ausente nos mocks legados. */
  id?: number;
  label: string;
  price: number;
  prev?: number;
  /** Unidades no pacote (`quantidade` da API): base do preço por unidade (#156). */
  quantidade?: number;
  /** `par` nos tipos "com pares" (#156): o unitário vira "o par". */
  unidade?: 'un' | 'par';
};

export type Product = {
  id: number;
  title: string;
  tag: string; // categoria
  pkgs: Pkg[];
  img?: ImageSourcePropType;
  /** Galeria (todas as fotos com url, na ordem); ausente nos mocks = só `img`. */
  images?: ImageSourcePropType[];
  /** Miniatura (`fotos[0].thumb_url`) p/ linhas pequenas; cai em `img` se ausente. */
  thumb?: ImageSourcePropType;
  promo?: boolean;
  lanc?: boolean;
  single?: boolean;
  /** Exclusividade (ADR 0015/#121) — mapeada de `Produto.exclusivo`. Ausente/`false`
   *  = produto aberto (comportamento atual). Precede promo/lanc na tag de destaque. */
  exclusivo?: boolean;
  /** Variações (#180): grupos de opção; vazio/ausente = produto sem variação. */
  variacoes?: { nome: string; valores: string[] }[];
  /** Variantes versão + cor (ADR 0022); vazio/ausente = só `variacoes` (contrato legado). */
  variantes?: import('@/lib/variacoes').Variante[];
};

// Mapa de imagens por id (reaproveitadas por similaridade, como no handoff).
const IMG = {
  aranha: require('../assets/products/aranha.png') as ImageSourcePropType,
  aranhaHolo: require('../assets/products/aranha-holo.png') as ImageSourcePropType,
  adrAzul: require('../assets/products/adr-azul.png') as ImageSourcePropType,
  adrPreto: require('../assets/products/adr-preto.png') as ImageSourcePropType,
  fe: require('../assets/products/fe.png') as ImageSourcePropType,
};

const imgMap: Record<number, ImageSourcePropType> = {
  764: IMG.aranha,
  765: IMG.aranha,
  770: IMG.aranhaHolo,
  768: IMG.aranhaHolo,
  728: IMG.aranhaHolo,
  553: IMG.aranha,
  751: IMG.adrAzul,
  400: IMG.adrPreto,
  409: IMG.adrPreto,
  278: IMG.fe,
};

const P = (
  id: number,
  title: string,
  tag: string,
  pkgs: Pkg[],
  flags: Partial<Pick<Product, 'promo' | 'lanc' | 'single' | 'exclusivo'>> = {},
): Product => ({ id, title, tag, pkgs, img: imgMap[id], ...flags });

export const products: Product[] = [
  P(764, 'Adesivo Aranha G Preta', 'Adesivos diversos',
    [{ label: 'Embalagem c/ 10', price: 24.9, prev: 29.0 }, { label: 'Unidade', price: 2.9 }],
    { promo: true }),
  P(765, 'Adesivo Aranha G Branca', 'Adesivos diversos',
    [{ label: 'Embalagem c/ 10', price: 24.9 }, { label: 'Unidade', price: 2.9 }]),
  P(768, 'Adesivo Aranha olog. G', 'Adesivos diversos',
    [{ label: 'Embalagem c/ 10', price: 31.5 }, { label: 'Unidade', price: 3.6 }],
    { lanc: true }),
  P(770, 'Kit Adesivos Sortidos G', 'Adesivos diversos',
    [
      { label: 'Unidade', price: 3.9 },
      { label: 'Cartela c/ 10', price: 34.0, prev: 39.0 },
      { label: 'Cartela c/ 50', price: 150.0 },
    ],
    { promo: true }),
  P(163, 'Adesivo Asa G verm. Refletiva', 'Adesivos de roda',
    [{ label: 'Cartela c/ 10 pares', price: 39.9, prev: 45.0 }],
    { promo: true }),
  P(166, 'Adesivo Asa G azul Refletiva', 'Adesivos de roda',
    [{ label: 'Cartela c/ 10 pares', price: 39.9 }]),
  P(728, 'Adesivo Asa olografico G', 'Adesivos de roda',
    [{ label: 'Embalagem c/ 10 pares', price: 44.0 }],
    { lanc: true }),
  P(751, 'Adesivo Tank G Asa Verm.', 'Adesivo prot. tank',
    [{ label: 'Unidade', price: 12.9, prev: 15.5 }],
    { promo: true }),
  P(553, 'Adesivo Amostradinho', 'Adesivos diversos',
    [{ label: 'Cartela c/ 100', price: 18.0 }, { label: 'Unidade', price: 0.25 }]),
  P(400, 'Adaptador Guidão Pop 100/110 preto', 'Produtos variados',
    [{ label: 'Unidade', price: 12.5 }], { single: true }),
  P(409, 'Adaptador Guidão Pop 100/110 verm.', 'Produtos variados',
    [{ label: 'Unidade', price: 12.5 }], { single: true }),
  P(278, 'Carteira p/ documentos "A Fé move"', 'Carteira p/ documentos',
    [{ label: 'Embalagem c/ 10', price: 45.0 }, { label: 'Unidade', price: 5.5 }],
    { lanc: true }),
  P(902, 'Capa de banco mod. original preta', 'Capa de banco',
    [{ label: 'Unidade', price: 38.0 }], { single: true }),
];

export const productById = (id: number) => products.find((p) => p.id === id);

export { brl } from '@/lib/brl';
