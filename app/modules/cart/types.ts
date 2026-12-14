/** Tipos do módulo carrinho — forma da API e forma da view (uniforme guest/server). */
import type { Product } from '@/mocks/products';
import type { Produto, ProdutoQuantidade } from '@/types/catalog';
import type { VariacaoLinha } from '@/lib/variacoes';

/** Item do carrinho como vem da API (`{ produto, quantidade, embalagem, alteracao }`). */
export type ApiCartItem = {
  produto: Produto;
  quantidade: number;
  embalagem: ProdutoQuantidade;
  /** Detalhamento por combinação (#180); `null` = linha sem variação. */
  variacoes?: VariacaoLinha[] | null;
  alteracao: unknown | null;
};

/**
 * Brinde ganho como vem no top-level do `GET /carrinhos` (`null` quando nenhuma
 * regra bateu). O `produto` chega cru na forma `Produto` do catálogo (ADR 0011).
 */
export type BrindeGanhoApi = {
  brinde_id: number;
  nome: string;
  produto: Produto;
  quantidade: number;
};

/**
 * Hint do próximo brinde por `valor_total` (`totais.proximo_brinde`) — só existe
 * p/ regras `valor_total` (`meta`/`falta` derivados do servidor). `null` quando
 * não há regra pendente. Regras `produto_gatilho`/`valor_categoria` não têm hint.
 */
export type ProximoBrindeApi = {
  brinde_id: number;
  nome: string;
  /** Limiar da regra (`condicao_valor`). */
  meta: number;
  /** `round(meta − subtotalBruto, 2)` — quanto falta p/ ganhar (>0 até bater). */
  falta: number;
  produto: Produto;
  quantidade: number;
};

/** Regra mensal que o cliente já ganhou este mês e que valeria neste carrinho (#154). */
export type BrindeJaGanhoApi = { brinde_id: number; nome: string; produto: Produto };

/** Totais curados do carrinho (mesma forma no servidor e no derive do guest). */
export type CartTotais = {
  itens_count: number;
  quantidade_total: number;
  subtotal: number;
  economia: number;
  /** Abatimento do cupom em R$ (`desconto` ≠ `economia` — ver ADR 0010). */
  desconto: number;
  total: number;
  proximo_brinde?: ProximoBrindeApi | null;
  brinde_ja_ganho_no_mes?: BrindeJaGanhoApi | null;
};

/** Cupom aplicado ao carrinho (atributo cart-level — ver ADR 0010). */
export type CartCupom = { codigo: string; tipo?: 'percent' | 'fixed' };

/** Resposta do carrinho da API (mesma forma em GET e em toda escrita). */
export type ApiCartResponse = {
  id: number;
  status: string;
  updated_at: string | null;
  itens: ApiCartItem[];
  /** O servidor sempre manda a forma cheia (`CartReconciler::view`); fixtures
      antigas podem trazer só `subtotal` — o mapper tolera com defaults. */
  totais: { itens_count: number; quantidade_total: number; subtotal: number } & Partial<CartTotais>;
  cupom?: CartCupom | null;
  /** Brinde ganho (top-level) — `null` quando nada foi ganho (ver ADR 0011). */
  brinde?: BrindeGanhoApi | null;
  tem_alteracoes: boolean;
};

/**
 * Resposta de `POST /api/carrinhos/validacoes` (preview do convidado + revalidação).
 * Forma parcial de propósito (só o que o app consome).
 */
export type ValidacaoResponse = {
  code: string;
  /** `resolved_quantidade` nulo = linha morta (produto apagado/inativo/categoria apagada). */
  items: { produto_id: number | null; resolved_quantidade: unknown | null }[];
  subtotal: number;
  desconto: number;
  total: number;
  cupom_erro: string | null;
  brinde?: BrindeGanhoApi | null;
  proximo_brinde?: ProximoBrindeApi | null;
  brinde_ja_ganho_no_mes?: BrindeJaGanhoApi | null;
};

/**
 * Linha do carrinho na forma da view — uniforme entre buffer-convidado e servidor.
 * Carrega um `Product` (compat `CartRow`/`PkgDrawer`/`ReviewRow`) + o índice da
 * embalagem escolhida e as chaves do servidor.
 */
export type CartLineView = {
  produto_id: number;
  quantidade_produto_id: number;
  qty: number;
  pkgIndex: number;
  product: Product;
  /** Detalhamento por combinação (#180) — `qty` é a soma dele quando presente. */
  variacoes?: VariacaoLinha[] | null;
};

/**
 * Brinde derivado dos totais do servidor p/ a view (ADR 0011). `ganho` = brinde já
 * conquistado (linha preço-0); `progresso` = próximo brinde por `valor_total` (barra).
 * Ambos são independentes — pode haver os dois, só um, ou nenhum. Sempre `null` no
 * buffer-convidado (o brinde só existe com carrinho servidor-side).
 */
export type CartBrindeView = {
  ganho: { brindeId: number; nome: string; product: Product; quantidade: number } | null;
  progresso: {
    brindeId: number;
    nome: string;
    product: Product;
    quantidade: number;
    meta: number;
    falta: number;
    /** `clamp(subtotalBruto / meta, 0..1)` — fração da barra (server manda meta/falta). */
    ratio: number;
  } | null;
  /** Já ganhou este brinde este mês (limite mensal, #154): a dica explica por que não vem. */
  jaGanhoNoMes?: { brindeId: number; product: Product } | null;
};

export type CartView = {
  id: number | null;
  status: string | null;
  itens: CartLineView[];
  /** Cupom aplicado (verdade do servidor quando logado; store local no guest). */
  cupom: CartCupom | null;
  /** Brinde derivado dos totais do servidor (`null`/`null` no guest). */
  brinde: CartBrindeView;
  /**
   * Abatimento do cupom em R$ — injetado pela borda (servidor logado, preview do
   * `validacoes` no guest). Os demais totais são derivados dos `itens` em
   * `computeCartTotals`, então mutações de item não os deixam stale; só o
   * `desconto` fica "colado" até re-aplicar/revalidar.
   */
  desconto: number;
};

/** Entrada de "adicionar ao carrinho" — o chamador já tem o `Product` em mãos. */
export type AddToCartInput = {
  product: Product;
  quantidade_produto_id: number;
  /** Incremento (default 1). Some à quantidade existente da linha. */
  quantidade?: number;
  /**
   * Detalhamento por combinação (#180). Quando vem, é o valor **final** da linha
   * (não incremento): `qty` vira a soma e substitui o que havia.
   */
  variacoes?: VariacaoLinha[];
};
