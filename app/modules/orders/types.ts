import type { VariacaoLinha } from '@/lib/variacoes';
import type { Categoria, Foto, ProdutoQuantidade } from '@/types/catalog';

export type PedidoStatusValue = 'confirmado' | 'em_separacao' | 'separado' | 'entregue' | 'cancelado';

export type StatusEvento = {
  de: PedidoStatusValue | null;
  para: PedidoStatusValue;
  created_at: string;
};

export type ApiPedidoItem = {
  id: number;
  title: string;
  quantidade: number;
  price: number;
  original_id?: number | null;
  categoria_id: number;
  categoria?: Categoria | null;
  fotos?: Foto | null;
  quantidades?: ProdutoQuantidade | null;
  /** Linha de brinde (compre-e-ganhe): preço 0, não é item pago. */
  brinde?: boolean;
  /** Variações congeladas no pedido (#180). */
  variacoes?: VariacaoLinha[] | null;
};

export type ApiPedidoResumo = {
  id: number;
  status: PedidoStatusValue;
  status_label: string;
  status_class: string;
  /** Subtotal dos itens congelados — antes do cupom. */
  valor: number;
  /** Cobrado: valor − desconto do cupom (ADR 0010). Opcional p/ API antiga. */
  total?: number;
  desconto?: number | string | null;
  cupom_codigo?: string | null;
  volumes: number;
  economia: number;
  created_at: string;
  status_eventos?: StatusEvento[];
  produtos?: ApiPedidoItem[];
};

export type ApiPedidoDetalhe = ApiPedidoResumo & {
  produtos: ApiPedidoItem[];
  status_eventos: StatusEvento[];
};
