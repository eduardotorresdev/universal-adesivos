/**
 * Máscara progressiva de telefone BR enquanto digita: "(11) 98765-4321" (celular)
 * ou "(11) 3456-7890" (fixo). Só formata — o backend normaliza (Telefone::normalizar).
 */
export function maskTelefone(v: string): string {
  const d = v.replace(/\D/g, '').slice(0, 11);
  if (d.length === 0) return '';
  if (d.length <= 2) return `(${d}`;
  const ddd = d.slice(0, 2);
  const rest = d.slice(2);
  const split = rest.length > 8 ? 5 : 4;
  if (rest.length <= split) return `(${ddd}) ${rest}`;
  return `(${ddd}) ${rest.slice(0, split)}-${rest.slice(split)}`;
}
