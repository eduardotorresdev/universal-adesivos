/** Mensagem de erro da API (ou do Error), com um fallback para o resto. */
export function extractApiError(e: unknown, fallback: string): string {
  // As chamadas de sessão usam `rawApi` (sem interceptor), então erros chegam como AxiosError cru.
  const data = (e as { response?: { data?: { message?: string } } })?.response?.data;
  if (data?.message) return data.message;
  if (e instanceof Error && e.message) return e.message;
  return fallback;
}
