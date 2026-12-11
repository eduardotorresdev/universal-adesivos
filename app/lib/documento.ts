/**
 * Exibe CPF/CNPJ com pontuação ("123.456.789-01", "12.345.678/0001-90"). O cadastro
 * guarda string livre (às vezes só dígitos); o que não tiver 11/14 dígitos volta como veio.
 */
export function formatCpfCnpj(v: string): string {
  const d = v.replace(/\D/g, '');
  if (d.length === 11) return d.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
  if (d.length === 14) return d.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
  return v;
}

/**
 * Máscara progressiva enquanto digita: CPF "000.000.000-00" (até 11 dígitos) ou
 * CNPJ "00.000.000/0000-00" (até 14). Só formata — o cadastro aceita string livre.
 */
export function maskCpfCnpj(v: string, pj: boolean): string {
  const d = v.replace(/\D/g, '').slice(0, pj ? 14 : 11);
  const groups = pj ? [2, 3, 3, 4, 2] : [3, 3, 3, 2];
  const seps = pj ? ['.', '.', '/', '-'] : ['.', '.', '-'];
  let out = '';
  let i = 0;
  groups.forEach((size, g) => {
    const part = d.slice(i, i + size);
    if (!part) return;
    out += (g > 0 ? seps[g - 1] : '') + part;
    i += size;
  });
  return out;
}
