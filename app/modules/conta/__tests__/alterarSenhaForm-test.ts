import { validateAlterarSenha, type AlterarSenhaFormState } from '@/modules/conta';

function state(overrides: Partial<AlterarSenhaFormState> = {}): AlterarSenhaFormState {
  return { senha_atual: 'atual123', senha: 'novasenha1', senha_confirmation: 'novasenha1', ...overrides };
}

describe('validateAlterarSenha', () => {
  it('reprova quando confirmação não bate', () => {
    expect(validateAlterarSenha(state({ senha_confirmation: 'outra' })).senha_confirmation).toBeDefined();
  });

  it('reprova quando nova menor que 8', () => {
    expect(validateAlterarSenha(state({ senha: 'curta', senha_confirmation: 'curta' })).senha).toBeDefined();
  });

  it('reprova quando senha atual vazia', () => {
    expect(validateAlterarSenha(state({ senha_atual: '' })).senha_atual).toBeDefined();
  });

  it('aprova quando os três campos ok', () => {
    expect(validateAlterarSenha(state())).toEqual({});
  });
});
