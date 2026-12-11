import { maskTelefone } from '@/lib/telefone';

describe('maskTelefone', () => {
  it('formata celular e fixo completos', () => {
    expect(maskTelefone('11987654321')).toBe('(11) 98765-4321');
    expect(maskTelefone('1134567890')).toBe('(11) 3456-7890');
  });

  it('formata parcialmente enquanto digita', () => {
    expect(maskTelefone('1')).toBe('(1');
    expect(maskTelefone('119')).toBe('(11) 9');
    expect(maskTelefone('1198765')).toBe('(11) 9876-5');
  });

  it('ignora não-dígitos, corta no 11º dígito e aceita vazio', () => {
    expect(maskTelefone('(11) 98765-43219999')).toBe('(11) 98765-4321');
    expect(maskTelefone('')).toBe('');
  });
});
