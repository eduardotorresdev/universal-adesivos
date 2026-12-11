import { formatEventStamp, formatShortDate } from '../logic/format';

const REF_YEAR = 2026;

describe('formatShortDate', () => {
  it('data_no_ano_corrente_vira_dia_e_mes_curto', () => {
    expect(formatShortDate('2026-05-28T14:32:00', REF_YEAR)).toBe('28 mai');
  });

  it('data_em_ano_passado_vira_numerico_completo', () => {
    expect(formatShortDate('2025-05-28T14:32:00', REF_YEAR)).toBe('28/05/2025');
  });
});

describe('formatEventStamp', () => {
  it('event_stamp_anexa_hora_ao_dia_mes', () => {
    expect(formatEventStamp('2026-05-28T14:32:00', REF_YEAR)).toBe('28 mai · 14:32');
  });
});
