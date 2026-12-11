/** "1 item" / "3 itens" — contagem com o substantivo no número certo. */
export function plural(n: number, singular: string, pluralForm: string): string {
  return `${n} ${n === 1 ? singular : pluralForm}`;
}

export const contarItens = (n: number) => plural(n, 'item', 'itens');
