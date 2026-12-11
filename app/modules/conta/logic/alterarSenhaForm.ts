/**
 * Lógica pura do fluxo "Alterar senha" (Cliente logado). Espelha o
 * `Site\AlterarSenhaRequest`: senha atual obrigatória, nova com mínimo de 8 e
 * confirmação igual.
 */
export const SENHA_MIN = 8;

export type AlterarSenhaFormState = {
  senha_atual: string;
  senha: string;
  senha_confirmation: string;
};

export type AlterarSenhaField = keyof AlterarSenhaFormState;

export type AlterarSenhaFieldErrors = Partial<Record<AlterarSenhaField, string>>;

export const emptyAlterarSenhaForm: AlterarSenhaFormState = {
  senha_atual: '',
  senha: '',
  senha_confirmation: '',
};

export function validateAlterarSenha(state: AlterarSenhaFormState): AlterarSenhaFieldErrors {
  const errors: AlterarSenhaFieldErrors = {};

  if (!state.senha_atual) {
    errors.senha_atual = 'Informe sua senha atual.';
  }
  if (!state.senha) {
    errors.senha = 'Informe a nova senha.';
  } else if (state.senha.length < SENHA_MIN) {
    errors.senha = `A senha deve ter ao menos ${SENHA_MIN} caracteres.`;
  }
  if (state.senha_confirmation !== state.senha) {
    errors.senha_confirmation = 'As senhas não coincidem.';
  }

  return errors;
}

export function isAlterarSenhaValid(state: AlterarSenhaFormState): boolean {
  return Object.keys(validateAlterarSenha(state)).length === 0;
}
