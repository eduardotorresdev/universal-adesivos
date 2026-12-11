/**
 * Serializa params no formato que o Laravel espera, incluindo objetos aninhados
 * e arrays: `filtros[marca_moto][]=honda&filtros[marca_moto][]=yamaha`.
 * Pula `undefined`/`null` (os services passam muitos params opcionais ausentes),
 * codifica só os valores (chaves/slugs já são seguros). Usado como
 * `paramsSerializer` do axios — o padrão não monta os brackets de array dentro
 * de objetos.
 */
export function serializeParams(params: Record<string, unknown>): string {
  const parts: string[] = [];

  const append = (key: string, value: unknown) => {
    if (value === undefined || value === null) return;

    if (Array.isArray(value)) {
      value.forEach((item) => {
        if (item === undefined || item === null) return;
        parts.push(`${key}[]=${encodeURIComponent(String(item))}`);
      });
    } else if (typeof value === 'object') {
      Object.entries(value as Record<string, unknown>).forEach(([k, v]) =>
        append(`${key}[${k}]`, v),
      );
    } else {
      parts.push(`${key}=${encodeURIComponent(String(value))}`);
    }
  };

  Object.entries(params).forEach(([key, value]) => append(key, value));
  return parts.join('&');
}
