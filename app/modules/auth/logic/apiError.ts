/**
 * Texto de erro para o usuário: a `message` que a API manda nas respostas 4xx (validação,
 * 401, 429…) ou o `fallback` amigável. Nunca o `e.message` (axios/SDK em inglês, como
 * "Network Error") nem a mensagem de um 5xx (crua do servidor, às vezes com APP_DEBUG).
 */
export function extractApiError(e: unknown, fallback: string): string {
  // As chamadas de sessão usam `rawApi` (sem interceptor), então erros chegam como AxiosError cru.
  const response = (e as { response?: { status?: number; data?: { message?: string } } })?.response;
  if ((response?.status ?? 0) >= 500) return fallback;
  return response?.data?.message || fallback;
}
