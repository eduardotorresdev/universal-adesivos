/**
 * Política de retry das queries: 1 nova tentativa só para falha de rede/5xx.
 * 4xx (404 de produto removido, 401, 422…) é resposta definitiva — repetir só
 * atrasa o estado de erro e duplica a requisição.
 */
export function shouldRetryQuery(failureCount: number, error: unknown): boolean {
  const status = (error as { response?: { status?: number } } | null)?.response?.status;
  if (status != null && status >= 400 && status < 500) return false;
  return failureCount < 1;
}
