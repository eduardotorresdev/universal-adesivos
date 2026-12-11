import { brl } from '@/lib/brl';

describe('brl', () => {
  it('formata centavos com vírgula', () => {
    expect(brl(24.9)).toBe('24,90');
    expect(brl(0)).toBe('0,00');
  });

  it('separa milhares com ponto', () => {
    expect(brl(2400)).toBe('2.400,00');
    expect(brl(1234567.891)).toBe('1.234.567,89');
  });

  it('mantém o sinal de valores negativos', () => {
    expect(brl(-1500.5)).toBe('-1.500,50');
  });
});
