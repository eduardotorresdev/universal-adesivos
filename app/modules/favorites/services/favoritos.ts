/**
 * Service dos Favoritos do Cliente — fonte de dados quando logado. Delega ao
 * client axios compartilhado (`@/services/api`, que injeta o Bearer token), que
 * bate nos endpoints de #63 (todos `auth:sanctum`, dono pelo token — ADR 0008):
 *
 *   GET    /api/favoritos                  → Produtos completos (mesma forma do catálogo)
 *   POST   /api/favoritos {produto_id}     → adiciona (idempotente)
 *   DELETE /api/favoritos/{produto_id}     → remove por produto_id (idempotente)
 *   POST   /api/favoritos/sincronizacoes   → merge do buffer do convidado no login
 *
 * Trocar a fonte é trocar só este arquivo — query e logic não mudam.
 */
import { api } from '@/services/api';
import { ApiCollectionResponse } from '@/types/api';
import { Produto } from '@/types/catalog';

export async function getFavoritos(): Promise<Produto[]> {
  const response = await api.get<ApiCollectionResponse<Produto>>('/api/favoritos');
  return response.data.data;
}

export async function addFavorito(produtoId: number): Promise<void> {
  await api.post('/api/favoritos', { produto_id: produtoId });
}

export async function removeFavorito(produtoId: number): Promise<void> {
  await api.delete(`/api/favoritos/${produtoId}`);
}

export async function syncFavoritos(produtoIds: number[]): Promise<void> {
  await api.post('/api/favoritos/sincronizacoes', { produto_ids: produtoIds });
}
