/**
 * O brinde exibido na revisão não entrou no pedido (ex.: limite esgotou entre a
 * revisão e o POST). Só quando não veio brinde nenhum — outro brinde não avisa.
 */
export function brindeEsgotado(
  exibido: { brindeId: number } | null | undefined,
  concedido: { brinde_id: number } | null | undefined,
): boolean {
  return !!exibido && !concedido;
}

/** Texto fixo (a rota só carrega o sinal — texto vindo de param seria injetável). */
export const AVISO_BRINDE_ESGOTADO =
  'O brinde não está mais disponível e não entrou no seu pedido. O pedido foi registrado normalmente.';
