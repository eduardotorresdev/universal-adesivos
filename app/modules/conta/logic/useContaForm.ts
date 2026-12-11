/**
 * Estado do formulário de edição da Conta. Fino: delega toda regra às funções
 * puras de `contaForm.ts` (testadas isoladamente). O presenter cuida do I/O
 * (estados/cidades/CEP via React Query) e chama `applyCep`/`selectEstado`.
 */
import { useCallback, useState } from 'react';

import { ClienteProfile } from '@/types/customer';
import { CepEndereco } from '@/types/location';
import {
  applyCepEndereco,
  ContaField,
  ContaFieldErrors,
  ContaFormState,
  initContaForm,
  selectEstado,
  toUpdateInput,
  validateContaForm,
} from './contaForm';

export function useContaForm(cliente: ClienteProfile) {
  const [state, setState] = useState<ContaFormState>(() => initContaForm(cliente));
  const [errors, setErrors] = useState<ContaFieldErrors>({});

  const clearError = useCallback((field: keyof ContaFormState) => {
    setErrors((prev) => (prev[field as ContaField] ? { ...prev, [field]: undefined } : prev));
  }, []);

  const setField = useCallback(
    <K extends keyof ContaFormState>(field: K, value: ContaFormState[K]) => {
      setState((prev) => ({ ...prev, [field]: value }));
      clearError(field);
    },
    [clearError],
  );

  const setEstado = useCallback((estadoId: number) => {
    setState((prev) => selectEstado(prev, estadoId));
  }, []);

  const setCidade = useCallback(
    (cidadeId: number) => {
      setState((prev) => ({ ...prev, cidade_id: cidadeId }));
      clearError('cidade_id');
    },
    [clearError],
  );

  const applyCep = useCallback((cep: CepEndereco) => {
    setState((prev) => applyCepEndereco(prev, cep));
  }, []);

  const reset = useCallback((next: ClienteProfile) => {
    setState(initContaForm(next));
    setErrors({});
  }, []);

  /** Valida localmente; devolve os erros (também os publica no estado). */
  const validate = useCallback((): ContaFieldErrors => {
    const next = validateContaForm(state);
    setErrors(next);
    return next;
  }, [state]);

  /** Marca um erro pontual num campo (ex.: e-mail já usado, vindo da API). */
  const setFieldError = useCallback((field: ContaField, message: string) => {
    setErrors((prev) => ({ ...prev, [field]: message }));
  }, []);

  return {
    state,
    errors,
    setField,
    setEstado,
    setCidade,
    applyCep,
    reset,
    validate,
    setFieldError,
    toUpdateInput: () => toUpdateInput(state),
  };
}
