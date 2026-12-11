/**
 * Service do carrinho — fonte de dados server-side (token = dono, ver ADR 0007).
 * Todos os endpoints devolvem a mesma forma `ApiCartResponse` (carrinho aberto
 * curado). Trocar a fonte é trocar só este arquivo.
 */
import { api } from '@/services/api';
import { paraPayload, type VariacaoLinha } from '@/lib/variacoes';
import type { ApiCartResponse, ValidacaoResponse } from '../types';

/** Contrato legado: o snapshot `variante` (só leitura, vindo do pedido) nunca sobe. */
const limpar = <T extends { variacoes?: VariacaoLinha[] }>(b: T): T =>
  b.variacoes ? { ...b, variacoes: paraPayload(b.variacoes) } : b;

export async function getCart(): Promise<ApiCartResponse> {
  const response = await api.get<ApiCartResponse>('/api/carrinhos');
  return response.data;
}

export async function addItem(body: {
  produto_id: number;
  quantidade_produto_id: number;
  quantidade: number;
  variacoes?: VariacaoLinha[];
}): Promise<ApiCartResponse> {
  const response = await api.post<ApiCartResponse>('/api/carrinhos/itens', limpar(body));
  return response.data;
}

export async function patchItem(
  produtoId: number,
  body: { quantidade?: number; quantidade_produto_id?: number; variacoes?: VariacaoLinha[] },
): Promise<ApiCartResponse> {
  const response = await api.patch<ApiCartResponse>(`/api/carrinhos/itens/${produtoId}`, limpar(body));
  return response.data;
}

export async function removeItem(produtoId: number): Promise<ApiCartResponse> {
  const response = await api.delete<ApiCartResponse>(`/api/carrinhos/itens/${produtoId}`);
  return response.data;
}

export async function clearItems(): Promise<ApiCartResponse> {
  const response = await api.delete<ApiCartResponse>('/api/carrinhos/itens');
  return response.data;
}

export async function syncCart(body: {
  itens: { produto_id: number; quantidade_produto_id: number; quantidade: number; variacoes?: VariacaoLinha[] }[];
  /** Cupom do buffer do convidado migrado no login (servidor revalida). */
  cupom_codigo?: string;
}): Promise<ApiCartResponse> {
  const response = await api.post<ApiCartResponse>('/api/carrinhos/sincronizacoes', { ...body, itens: body.itens.map(limpar) });
  return response.data;
}

/** Aplica um cupom no carrinho do Cliente (logado). 422 `CUPOM_*` se inválido. */
export async function applyCoupon(codigo: string): Promise<ApiCartResponse> {
  const response = await api.post<ApiCartResponse>('/api/carrinhos/cupons', { codigo });
  return response.data;
}

/** Remove o cupom aplicado (logado, idempotente). */
export async function removeCoupon(): Promise<ApiCartResponse> {
  const response = await api.delete<ApiCartResponse>('/api/carrinhos/cupons');
  return response.data;
}

/**
 * Preview do carrinho do convidado (e revalidação): traz `desconto`/`total` +
 * `cupom_erro`. Guest manda `cupom_codigo` no corpo; logado leria do carrinho.
 */
export async function validateCart(body: {
  produtos: { id: number; quantidade: number; quantidade_produto: { id: number }; variacoes?: VariacaoLinha[] }[];
  cupom_codigo?: string;
  device_id?: string;
}): Promise<ValidacaoResponse> {
  const response = await api.post<ValidacaoResponse>('/api/carrinhos/validacoes', { ...body, produtos: body.produtos.map(limpar) });
  return response.data;
}
