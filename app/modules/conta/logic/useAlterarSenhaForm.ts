/**
 * Estado + submit do fluxo "Alterar senha". Delega validação às funções puras de
 * `alterarSenhaForm.ts` e persiste via `useAlterarSenhaCliente`. O erro 422 de
 * senha atual incorreta (preservado por `alterarSenhaCliente`) cai no campo
 * `senha_atual`.
 */
import { useCallback, useState } from 'react';

import { useAlterarSenhaCliente } from '@/hooks/useCustomer';
import {
  AlterarSenhaField,
  AlterarSenhaFieldErrors,
  AlterarSenhaFormState,
  emptyAlterarSenhaForm,
  validateAlterarSenha,
} from './alterarSenhaForm';

type ApiValidationError = {
  response?: { status?: number; data?: { message?: string; errors?: Record<string, string[] | string> } };
  message?: string;
};

type ParsedError = { fieldErrors: AlterarSenhaFieldErrors; general?: string };

/**
 * Separa erro de validação 422 (mapeável em campo, ex.: senha atual incorreta) de
 * qualquer outra falha (401 de sessão expirada, rede, 500) — que vira um erro
 * geral honesto em vez de ser rotulada como "senha atual incorreta".
 */
function parseError(e: unknown): ParsedError {
  const err = e as ApiValidationError;
  const status = err?.response?.status;
  const data = err?.response?.data;

  if (status === 422 && data?.errors) {
    const mapped: AlterarSenhaFieldErrors = {};
    for (const field of ['senha_atual', 'senha', 'senha_confirmation'] as AlterarSenhaField[]) {
      const messages = data.errors[field];
      if (messages) mapped[field] = Array.isArray(messages) ? messages[0] : messages;
    }
    if (Object.keys(mapped).length > 0) return { fieldErrors: mapped };
  }

  if (status === 401) {
    return { fieldErrors: {}, general: 'Sua sessão expirou. Entre novamente para alterar a senha.' };
  }

  return { fieldErrors: {}, general: data?.message ?? 'Não foi possível alterar a senha. Tente novamente.' };
}

export function useAlterarSenhaForm(onDone?: () => void) {
  const mutation = useAlterarSenhaCliente();
  const [state, setState] = useState<AlterarSenhaFormState>(emptyAlterarSenhaForm);
  const [errors, setErrors] = useState<AlterarSenhaFieldErrors>({});
  const [generalError, setGeneralError] = useState<string | null>(null);

  const setField = useCallback((field: AlterarSenhaField, value: string) => {
    setState((prev) => ({ ...prev, [field]: value }));
    setErrors((prev) => (prev[field] ? { ...prev, [field]: undefined } : prev));
    setGeneralError(null);
  }, []);

  const reset = useCallback(() => {
    setState(emptyAlterarSenhaForm);
    setErrors({});
    setGeneralError(null);
    mutation.reset();
  }, [mutation]);

  const submit = useCallback(async () => {
    if (mutation.isPending) return;

    setGeneralError(null);
    const localErrors = validateAlterarSenha(state);
    setErrors(localErrors);
    if (Object.keys(localErrors).length > 0) return;

    try {
      await mutation.mutateAsync(state);
      setState(emptyAlterarSenhaForm);
      setErrors({});
      onDone?.();
    } catch (e) {
      const parsed = parseError(e);
      setErrors(parsed.fieldErrors);
      setGeneralError(parsed.general ?? null);
    }
  }, [mutation, state, onDone]);

  return {
    state,
    errors,
    generalError,
    setField,
    submit,
    reset,
    isSubmitting: mutation.isPending,
  };
}
