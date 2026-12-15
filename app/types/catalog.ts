import { PaginationMeta } from '@/types/api';

export type Foto = {
  id: number;
  hash?: string | null;
  path?: string | null;
  thumb_path?: string | null;
  url?: string | null;
  thumb_url?: string | null;
};

export type Categoria = {
  id: number;
  title: string;
  slug: string;
  status_id: number;
  titulo?: string;
  nome?: string;
  foto?: Foto | null;
};

export type ProdutoQuantidade = {
  id: number;
  prev_price?: number | null;
  price: number;
  quantidade_tipo_id?: number;
  quantidade_tipo?: number;
  quantidade: number;
  label: string;
  /** O que a `quantidade` conta: `par` nos tipos "com pares", `un` nos demais (#156). */
  unidade?: 'un' | 'par';
};

export type Produto = {
  id: number;
  title: string;
  description?: string | null;
  categoria_id: number;
  categoria?: Categoria;
  fotos: Foto[];
  quantidades: ProdutoQuantidade[];
  quantidade?: ProdutoQuantidade | null;
  /** Exclusividade (ADR 0015) — só presente para quem é elegível (gating é
   *  server-side); ausente/`false` = produto aberto, comportamento atual. */
  exclusivo?: boolean;
  /** Variações (#180): grupos de opção (Modelo, Cor…); ausente/`null` = sem variação. */
  variacoes?: { nome: string; valores: string[] }[] | null;
  /** Variantes versão + cor (ADR 0022, aditivo): ausente/`null` = API sem a migração → só `variacoes`. */
  variantes?: { versao?: string | null; cor?: { nome: string; hex?: string | null } | null }[] | null;
};

export type FiltroOpcao = {
  id: number;
  slug: string;
  label: string;
  value?: string | null;
  parent_slug?: string | null;
  ano_inicio?: number | null;
  ano_fim?: number | null;
  metadata?: Record<string, unknown> | null;
  children: FiltroOpcao[];
};

export type FiltroCilindradaGroup = {
  id: number;
  slug: string;
  label: string;
  modelos: Array<{
    id: number;
    slug: string;
    label: string;
    marca_slug?: string | null;
    total: number;
  }>;
};

export type FiltroCatalogo = {
  id: number;
  slug: string;
  label: string;
  tipo: string;
  parent_slug?: string | null;
  depends_on?: string | null;
  render_type: 'default' | 'year_range' | 'color_swatch';
  options: FiltroOpcao[];
  groups: FiltroCilindradaGroup[];
};

export type FiltroPreviewOption = {
  slug: string;
  label: string;
  total: number;
  selected: boolean;
  disabled: boolean;
};

export type FiltroPreview = {
  slug: string;
  label: string;
  options: FiltroPreviewOption[];
};

export type FiltrosPreview = {
  total: number;
  produtos: Produto[];
  filtros: FiltroPreview[];
};

export type Banner = {
  id: number;
  link?: string | null;
  status_id: number;
  foto?: Foto | null;
};

export type ProdutosParams = {
  categoriaId?: number;
  categoriaSlug?: string;
  search?: string;
  /** `preco`/`-preco` = menor preço entre as embalagens (#106); ausente = título. */
  sort?: 'preco' | '-preco';
  scope?: 'promocoes' | 'lancamentos';
  filtros?: Record<string, string[]>;
  page?: number;
  perPage?: number;
};

export type FiltrosPreviewParams = ProdutosParams & {
  previewLimit?: number;
};

export type ProdutosPage = {
  data: Produto[];
  meta: PaginationMeta;
};

/** Barra Marca › Modelo › Ano (`GET /api/categorias/barras`, categorização v2). `slug` null = "Todas/Todos". */
export type BarraOpcao = { slug: string | null; label: string; total: number; ativo: boolean };
export type BarraLinha = { faceta: 'marca_moto' | 'modelo_moto' | 'ano'; rotulo: string; opcoes: BarraOpcao[] };
export type Barra = {
  linhas: BarraLinha[];
  caminho: { faceta: string; slug: string; label: string }[];
  /** Há cilindrada, cor, acabamento ou tema com produto: o botão Filtros tem o que mostrar. */
  filtros_extras: boolean;
};
