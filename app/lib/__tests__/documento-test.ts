import { formatCpfCnpj, maskCpfCnpj } from '@/lib/documento';

describe('formatCpfCnpj', () => {
  it('pontua CPF e CNPJ guardados só com dígitos', () => {
    expect(formatCpfCnpj('57943909054')).toBe('579.439.090-54');
    expect(formatCpfCnpj('45152267000132')).toBe('45.152.267/0001-32');
  });

  it('repontua o que já veio formatado e devolve o resto como veio', () => {
    expect(formatCpfCnpj('45.152.267/0001-32')).toBe('45.152.267/0001-32');
    expect(formatCpfCnpj('123')).toBe('123');
  });
});

describe('maskCpfCnpj', () => {
  it('pontua o CPF progressivamente e corta em 11 dígitos', () => {
    expect(maskCpfCnpj('579', false)).toBe('579');
    expect(maskCpfCnpj('5794', false)).toBe('579.4');
    expect(maskCpfCnpj('5794390905', false)).toBe('579.439.090-5');
    expect(maskCpfCnpj('579.439.090-541', false)).toBe('579.439.090-54');
  });

  it('pontua o CNPJ progressivamente e corta em 14 dígitos', () => {
    expect(maskCpfCnpj('45', true)).toBe('45');
    expect(maskCpfCnpj('451522670', true)).toBe('45.152.267/0');
    expect(maskCpfCnpj('451522670001329', true)).toBe('45.152.267/0001-32');
  });

  it('apagar tudo deixa o campo vazio', () => {
    expect(maskCpfCnpj('', false)).toBe('');
  });
});
