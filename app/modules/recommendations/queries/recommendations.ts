/**
 * Query de Recomendação (React Query). `enabled` só quando há itens no
 * carrinho **e** o device_id já resolveu — evita disparar sem device_id e
 * refetchar em seguida (D2: telemetria coerente guest+logado).
 */
import { useQuery } from '@tanstack/react-query';

import { mapRecomendacao } from '../logic/mapRecomendacao';
import { buildConsultaPayload } from '../logic/payload';
import { postRecomendacoes } from '../services/recommendations';
import type { RecommendationView } from '../types';
import { recommendationsKeys } from './recommendationsKeys';

export function useRecommendationsQuery(produtoIds: number[], deviceId: string | undefined) {
  return useQuery({
    queryKey: recommendationsKeys.forCart(produtoIds),
    queryFn: () => postRecomendacoes(buildConsultaPayload(produtoIds, deviceId as string)),
    select: (data): RecommendationView[] => data.recomendacoes.map(mapRecomendacao),
    enabled: produtoIds.length > 0 && deviceId !== undefined,
  });
}
