import { ProdutoQuantidade } from '@/types/catalog';

export type CartValidationIssue = {
  index: number;
  produto_id: number;
  title?: string | null;
  stale_quantidade_id?: number | null;
  resolved_quantidade: ProdutoQuantidade | null;
  available_quantidades?: ProdutoQuantidade[];
  /** Variações (#180): combinação enviada não existe mais no produto. */
  variacoes_alteradas?: boolean;
  resolved_variacoes?: { opcoes: string[]; quantidade: number }[] | null;
};

export type CartValidationResult = {
  code: string;
  items: CartValidationIssue[];
};

export type PedidoResumo = {
  id: number;
  /** Brinde concedido no `POST /api/pedidos` (null se nenhum). */
  brinde?: { brinde_id: number; nome: string } | null;
  nome?: string | null;
  telefone?: string | null;
  observacoes?: string | null;
  nome_curto?: string;
  nome_completo?: string;
  valor: number;
  total_unitario: number;
  volumes: number;
};
