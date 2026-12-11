const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** Ano corrente → "28 mai"; ano diferente → "28/05/2025". */
export function formatShortDate(iso: string, refYear: number): string {
  const d = new Date(iso);
  const day = String(d.getDate()).padStart(2, '0');

  if (d.getFullYear() === refYear) {
    return `${day} ${MONTHS[d.getMonth()]}`;
  }

  const month = String(d.getMonth() + 1).padStart(2, '0');
  return `${day}/${month}/${d.getFullYear()}`;
}

/** `formatShortDate` + " · HH:mm" → "28 mai · 14:32". */
export function formatEventStamp(iso: string, refYear: number): string {
  const d = new Date(iso);
  const hh = String(d.getHours()).padStart(2, '0');
  const mm = String(d.getMinutes()).padStart(2, '0');
  return `${formatShortDate(iso, refYear)} · ${hh}:${mm}`;
}
