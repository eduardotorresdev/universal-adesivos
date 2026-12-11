/** Formata número como moeda BRL (sem o "R$"): 24.9 → "24,90"; 2400 → "2.400,00". */
export function brl(v: number): string {
  const [int, dec] = Math.abs(v).toFixed(2).split('.');
  return `${v < 0 ? '-' : ''}${int.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${dec}`;
}
