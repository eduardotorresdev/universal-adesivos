import { CONFIRMACAO_EXCLUSAO, isConfirmacaoExclusaoValida } from '@/modules/conta';

describe('isConfirmacaoExclusaoValida', () => {
  it('aceita a palavra de confirmação exata', () => {
    expect(isConfirmacaoExclusaoValida(CONFIRMACAO_EXCLUSAO)).toBe(true);
  });

  it('ignora caixa e espaços nas pontas', () => {
    expect(isConfirmacaoExclusaoValida('  excluir ')).toBe(true);
    expect(isConfirmacaoExclusaoValida('Excluir')).toBe(true);
  });

  it('recusa vazio, parcial ou outra palavra', () => {
    expect(isConfirmacaoExclusaoValida('')).toBe(false);
    expect(isConfirmacaoExclusaoValida('EXCLU')).toBe(false);
    expect(isConfirmacaoExclusaoValida('EXCLUIR CONTA')).toBe(false);
    expect(isConfirmacaoExclusaoValida('sim')).toBe(false);
  });
});
