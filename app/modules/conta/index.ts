export { useContaProfile, buildContaProfile } from './logic/useContaProfile';
export type { ContaProfile, ContaSection, ContaRow } from './logic/useContaProfile';

export {
  initContaForm,
  validateContaForm,
  isContaFormValid,
  toUpdateInput,
  applyCepEndereco,
  selectEstado,
  PESSOA_FISICA,
  PESSOA_JURIDICA,
} from './logic/contaForm';
export type { ContaFormState, ContaField, ContaFieldErrors } from './logic/contaForm';
export { useContaForm } from './logic/useContaForm';

export {
  validateAlterarSenha,
  isAlterarSenhaValid,
  emptyAlterarSenhaForm,
  SENHA_MIN,
} from './logic/alterarSenhaForm';
export type {
  AlterarSenhaFormState,
  AlterarSenhaField,
  AlterarSenhaFieldErrors,
} from './logic/alterarSenhaForm';
export { useAlterarSenhaForm } from './logic/useAlterarSenhaForm';

export { LEGAL_LINKS, legalUrl } from './logic/legalLinks';
export type { LegalDoc, LegalLink } from './logic/legalLinks';

export {
  CONFIRMACAO_EXCLUSAO,
  isConfirmacaoExclusaoValida,
  EXCLUSAO_APAGADO,
  EXCLUSAO_MANTIDO,
} from './logic/excluirContaForm';
export { useExcluirContaForm } from './logic/useExcluirContaForm';
